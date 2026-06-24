<?php

use App\Models\Certificate;
use App\Models\User;
use App\Support\Certification\CertificatePdfGenerator;
use App\Support\Certification\CertificateTemplateDataBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function certificatePdfGeneratorCertificate(array $attributes = []): Certificate
{
    return Certificate::factory()->create(array_merge([
        'certificate_number' => 'FLEXEE-CF-PDF-'.substr((string) str()->uuid(), 0, 8),
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
        'issued_at' => now()->subDay()->setTime(10, 0),
        'metadata' => ['existing_key' => 'preserved'],
    ], $attributes));
}

it('generates a PDF for an issued pending generation certificate', function () {
    Storage::fake('local');
    $certificate = certificatePdfGeneratorCertificate();
    $generatedBy = User::factory()->create();

    $result = app(CertificatePdfGenerator::class)->generate($certificate, $generatedBy);
    $fresh = $certificate->fresh();
    $path = 'certificates/'.$certificate->id.'/certificate.pdf';

    expect($result['generated'])->toBeTrue()
        ->and($result['path'])->toBe($path)
        ->and($fresh->status)->toBe(Certificate::STATUS_GENERATED)
        ->and($fresh->metadata['pdf_path'])->toBe($path)
        ->and($fresh->metadata['pdf_generated_at'])->not->toBeNull()
        ->and($fresh->metadata['pdf_generated_by_user_id'])->toBe($generatedBy->id)
        ->and($fresh->metadata['existing_key'])->toBe('preserved')
        ->and(Storage::disk('local')->exists($path))->toBeTrue()
        ->and(strlen(Storage::disk('local')->get($path)))->toBeGreaterThan(100)
        ->and($result['certificate']->is($fresh))->toBeTrue();
});

it('uses a deterministic path and is idempotent on rerun', function () {
    Storage::fake('local');
    $certificate = certificatePdfGeneratorCertificate([
        'certificate_number' => 'FLEXEE-CF-IDEMPOTENT',
    ]);
    $generatedBy = User::factory()->create();
    $generator = app(CertificatePdfGenerator::class);

    $first = $generator->generate($certificate, $generatedBy);
    $second = $generator->generate($certificate->fresh(), $generatedBy);

    expect($first['path'])->toBe($second['path'])
        ->and($certificate->fresh()->certificate_number)->toBe('FLEXEE-CF-IDEMPOTENT')
        ->and(Certificate::query()->where('enrollment_id', $certificate->enrollment_id)->count())->toBe(1)
        ->and(collect(Storage::disk('local')->allFiles())->filter(fn (string $file) => $file === $first['path'])->count())->toBe(1);
});

it('generates a PDF for an already generated certificate', function () {
    Storage::fake('local');
    $certificate = certificatePdfGeneratorCertificate([
        'status' => Certificate::STATUS_GENERATED,
    ]);

    $result = app(CertificatePdfGenerator::class)->generate($certificate, User::factory()->create());

    expect($result['generated'])->toBeTrue()
        ->and($certificate->fresh()->status)->toBe(Certificate::STATUS_GENERATED)
        ->and(Storage::disk('local')->exists($result['path']))->toBeTrue();
});

it('refuses revoked certificates', function () {
    Storage::fake('local');
    $certificate = certificatePdfGeneratorCertificate([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now(),
        'revocation_reason' => 'Revoked before generation',
    ]);
    $original = $certificate->fresh()->getAttributes();

    app(CertificatePdfGenerator::class)->generate($certificate, User::factory()->create());
})->throws(\DomainException::class, 'Revoked certificates cannot be generated.');

it('does not mutate a revoked certificate when refusing generation', function () {
    Storage::fake('local');
    $certificate = certificatePdfGeneratorCertificate([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now(),
        'revocation_reason' => 'Revoked before generation',
    ]);
    $original = $certificate->fresh()->getAttributes();

    try {
        app(CertificatePdfGenerator::class)->generate($certificate, User::factory()->create());
    } catch (\DomainException) {
        //
    }

    expect($certificate->fresh()->getAttributes())->toBe($original)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('does not expose public or signed URLs in metadata', function () {
    Storage::fake('local');
    $certificate = certificatePdfGeneratorCertificate();

    app(CertificatePdfGenerator::class)->generate($certificate, User::factory()->create());

    expect($certificate->fresh()->metadata)->toHaveKey('pdf_path')
        ->not->toHaveKey('public_url')
        ->not->toHaveKey('signed_url')
        ->not->toHaveKey('download_url')
        ->not->toHaveKey('verification_url');
});

it('uses CertificateTemplateDataBuilder data', function () {
    Storage::fake('local');
    $certificate = certificatePdfGeneratorCertificate();
    $generatedBy = User::factory()->create();
    $builderWasUsed = false;

    $builder = new class($builderWasUsed) extends CertificateTemplateDataBuilder
    {
        public function __construct(private bool &$builderWasUsed)
        {
        }

        public function build(Certificate $certificate): array
        {
            $this->builderWasUsed = true;

            return [
                'certificate' => [
                    'id' => (string) $certificate->id,
                    'certificate_number' => 'BUILDER-PDF-CERT',
                    'status' => $certificate->status,
                    'issued_at' => '2026-06-01 00:00:00',
                    'issued_date_display' => 'Jun 1, 2026',
                    'revoked_at' => null,
                    'revoked_date_display' => null,
                    'revocation_reason' => null,
                ],
                'student' => ['id' => 'student-id', 'name' => 'PDF Builder Student', 'email' => 'student@example.test'],
                'course' => ['id' => 'course-id', 'name' => 'PDF Builder Course', 'session_code' => 'PDF'],
                'institution' => ['id' => null, 'name' => 'PDF Builder Institution'],
                'firm' => ['id' => null, 'name' => 'PDF Builder Firm'],
                'quarter' => ['id' => null, 'quarter_number' => 4],
                'issuer' => ['id' => null, 'name' => 'PDF Builder Issuer', 'email' => 'issuer@example.test'],
                'revoked_by' => ['id' => null, 'name' => null, 'email' => null],
                'program' => [
                    'title' => 'PDF Builder Program',
                    'completion_text' => 'completed through builder data.',
                ],
                'verification' => ['public_verification_enabled' => false, 'verification_url' => null],
            ];
        }
    };

    $result = (new CertificatePdfGenerator($builder))->generate($certificate, $generatedBy);

    expect($builderWasUsed)->toBeTrue()
        ->and(Storage::disk('local')->exists($result['path']))->toBeTrue()
        ->and(strlen(Storage::disk('local')->get($result['path'])))->toBeGreaterThan(100);
});
