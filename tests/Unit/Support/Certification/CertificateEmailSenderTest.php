<?php

use App\Mail\CertificateGeneratedMail;
use App\Models\Certificate;
use App\Models\User;
use App\Support\Certification\CertificateEmailSender;
use App\Support\Certification\CertificatePdfGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function certificateEmailSenderCertificate(array $attributes = [], bool $storePdf = true): Certificate
{
    $certificate = Certificate::factory()->create(array_merge([
        'certificate_number' => 'FLEXEE-CF-EMAIL-'.substr((string) str()->uuid(), 0, 8),
        'status' => Certificate::STATUS_GENERATED,
        'issued_at' => now()->subDay()->setTime(10, 0),
        'metadata' => [
            'pdf_path' => 'certificates/email-test-'.str()->uuid().'/certificate.pdf',
            'pdf_generated_at' => now()->subHour()->toDateTimeString(),
            'pdf_generated_by_user_id' => User::factory()->create()->id,
        ],
    ], $attributes));

    $path = data_get($certificate->metadata, 'pdf_path');

    if ($storePdf && is_string($path) && $path !== '') {
        Storage::disk('local')->put($path, '%PDF-1.4 fake email certificate');
    }

    return $certificate;
}

it('sends email for a generated non-revoked certificate with an existing PDF', function () {
    Mail::fake();
    Storage::fake('local');
    $certificate = certificateEmailSenderCertificate();
    $sentBy = User::factory()->create();

    $result = app(CertificateEmailSender::class)->send($certificate, $sentBy);
    $fresh = $certificate->fresh();

    Mail::assertSent(CertificateGeneratedMail::class, function (CertificateGeneratedMail $mail) use ($certificate) {
        return $mail->hasTo($certificate->user->email)
            && $mail->certificate->is($certificate);
    });

    expect($result['sent'])->toBeTrue()
        ->and($result['recipient'])->toBe($certificate->user->email)
        ->and($fresh->status)->toBe(Certificate::STATUS_GENERATED)
        ->and($fresh->metadata['email_sent_at'])->not->toBeNull()
        ->and($fresh->metadata['email_sent_by_user_id'])->toBe($sentBy->id)
        ->and($fresh->metadata['email_sent_to'])->toBe($certificate->user->email)
        ->and($fresh->metadata)->not->toHaveKey('public_url')
        ->and($fresh->metadata)->not->toHaveKey('download_url')
        ->and($fresh->metadata)->not->toHaveKey('verification_url')
        ->and($result['certificate']->is($fresh))->toBeTrue();
});

it('builds an email with the certificate context and attachment', function () {
    Storage::fake('local');
    $certificate = certificateEmailSenderCertificate();
    $path = data_get($certificate->metadata, 'pdf_path');
    $templateData = app(\App\Support\Certification\CertificateTemplateDataBuilder::class)->build($certificate);

    $mail = new CertificateGeneratedMail($certificate, $templateData, $path);

    expect($mail->envelope()->subject)->toBe('Your FLEXEE Corporate Finance certificate is ready')
        ->and($mail->content()->view)->toBe('emails.certificates.generated')
        ->and($mail->attachments())->toHaveCount(1);
});

it('refuses certificates that are pending revoked missing path missing file or missing recipient email', function (array $attributes, bool $storePdf, string $message) {
    Mail::fake();
    Storage::fake('local');
    if (($attributes['user_id'] ?? null) === 'missing-email-user') {
        $attributes['user_id'] = User::factory()->create(['email' => ''])->id;
    }
    $certificate = certificateEmailSenderCertificate($attributes, $storePdf);

    try {
        app(CertificateEmailSender::class)->send($certificate, User::factory()->create());
    } catch (\DomainException $exception) {
        expect($exception->getMessage())->toBe($message);

        return;
    }

    $this->fail('Expected DomainException was not thrown.');
})->with([
    'pending' => [[
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ], true, 'Only generated certificates can be emailed.'],
    'revoked' => [[
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now(),
        'revocation_reason' => 'Revoked before email',
    ], true, 'Revoked certificates cannot be emailed.'],
    'missing path' => [[
        'metadata' => [],
    ], false, 'Generated certificate PDF file is missing.'],
    'missing file' => [[], false, 'Generated certificate PDF file is missing.'],
    'missing email' => [[
        'user_id' => 'missing-email-user',
    ], true, 'Certificate recipient email is missing.'],
]);

it('does not generate PDFs or create duplicate certificates', function () {
    Mail::fake();
    Storage::fake('local');
    $certificate = certificateEmailSenderCertificate();
    $originalCount = Certificate::query()->count();

    app()->instance(CertificatePdfGenerator::class, new class
    {
        public function generate(): array
        {
            throw new RuntimeException('Email delivery must not generate PDFs.');
        }
    });

    app(CertificateEmailSender::class)->send($certificate, User::factory()->create());

    expect(Certificate::query()->count())->toBe($originalCount)
        ->and(Certificate::query()->where('enrollment_id', $certificate->enrollment_id)->count())->toBe(1);
});
