<?php

use App\Livewire\Public\CertificateVerification;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function phase5PublicCertificateAuditCertificate(array $attributes = []): Certificate
{
    $unique = (string) str()->uuid();
    $student = User::factory()->create([
        'name' => 'Audit Public Student',
        'email' => 'audit-private-student-'.$unique.'@example.test',
    ]);
    $issuer = User::factory()->create([
        'name' => 'Audit Private Issuer',
        'email' => 'audit-private-issuer-'.$unique.'@example.test',
    ]);
    $revoker = User::factory()->create([
        'name' => 'Audit Private Revoker',
        'email' => 'audit-private-revoker-'.$unique.'@example.test',
    ]);
    $course = Course::factory()->create([
        'name' => 'Audit Public Course',
    ]);
    $firm = Firm::factory()->for($course)->create([
        'name' => 'Audit Private Firm',
    ]);
    $quarter = CourseQuarter::factory()->for($course)->create();
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'assigned_to_firm_id' => $firm->id,
    ]);

    return Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($course)
        ->forFirm($firm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->revokedBy($revoker)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-PUBLIC-AUDIT-123',
            'status' => Certificate::STATUS_GENERATED,
            'issued_at' => now()->setDate(2026, 5, 16)->setTime(10, 0),
            'revoked_at' => null,
            'revocation_reason' => null,
            'metadata' => [
                'pdf_path' => 'certificates/private-audit/certificate.pdf',
                'public_url' => 'https://example.test/public',
                'signed_url' => 'https://example.test/signed',
                'download_url' => 'https://example.test/download',
                'verification_url' => 'https://example.test/verify',
                'engine_result_field' => 'bs_cash',
                'statement_field' => 'cf_net_income',
            ],
        ], $attributes));
}

it('audits public certificate verification route inventory', function () {
    expect(Route::has('public.certificates.verify'))->toBeTrue()
        ->and(Route::has('public.certificates.download'))->toBeFalse()
        ->and(Route::has('public.certificates.pdf'))->toBeFalse()
        ->and(Route::has('public.certificates.email'))->toBeFalse()
        ->and(Route::has('public.certificates.index'))->toBeFalse()
        ->and(Route::has('public.certificates.search'))->toBeFalse()
        ->and(Route::has('public.certificates.autocomplete'))->toBeFalse()
        ->and(Route::has('public.certificates.reissue'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.bulk-generate'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.bulk-email'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.template'))->toBeFalse();
});

it('allows unauthenticated access with throttle and renders the initial form', function () {
    $route = Route::getRoutes()->getByName('public.certificates.verify');

    expect($route?->gatherMiddleware())->toContain('throttle:10,1');

    $this->get(route('public.certificates.verify'))
        ->assertOk()
        ->assertSee('Verify Certificate')
        ->assertSee('Certificate number')
        ->assertSee('Verify Certificate')
        ->assertDontSee('Login');
});

it('audits exact lookup behavior and safe not found states', function () {
    $certificate = phase5PublicCertificateAuditCertificate();

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee('Certificate verified.')
        ->assertSee($certificate->certificate_number);

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', '  '.$certificate->certificate_number.'  ')
        ->call('verify')
        ->assertSet('certificateNumber', $certificate->certificate_number)
        ->assertSee('Certificate verified.');

    foreach ([
        substr($certificate->certificate_number, 0, -3),
        $certificate->certificate_number.'-NEARBY',
        'FLEXEE-CF-PUBLIC-AUDIT-%',
        '',
        'FLEXEE-CF-UNKNOWN',
    ] as $input) {
        $component = Livewire::test(CertificateVerification::class)
            ->set('certificateNumber', $input)
            ->call('verify');

        if ($input === '') {
            $component->assertHasErrors(['certificateNumber' => 'required']);
        } else {
            $component
                ->assertSee('Certificate not found.')
                ->assertDontSee('Certificate verified.')
                ->assertDontSee('FLEXEE-CF-PUBLIC-AUDIT-123');
        }
    }
});

it('audits public status behavior for pending generated and revoked certificates', function () {
    $pending = phase5PublicCertificateAuditCertificate([
        'certificate_number' => 'FLEXEE-CF-PUBLIC-AUDIT-PENDING',
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ]);
    $generated = phase5PublicCertificateAuditCertificate([
        'certificate_number' => 'FLEXEE-CF-PUBLIC-AUDIT-GENERATED',
        'status' => Certificate::STATUS_GENERATED,
    ]);
    $revoked = phase5PublicCertificateAuditCertificate([
        'certificate_number' => 'FLEXEE-CF-PUBLIC-AUDIT-REVOKED',
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now()->setDate(2026, 6, 1)->setTime(11, 30),
        'revocation_reason' => 'Internal revocation details',
    ]);

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $pending->certificate_number)
        ->call('verify')
        ->assertSee('Certificate verified.')
        ->assertSee(Certificate::STATUS_ISSUED_PENDING_GENERATION);

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $generated->certificate_number)
        ->call('verify')
        ->assertSee('Certificate verified.')
        ->assertSee(Certificate::STATUS_GENERATED);

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $revoked->certificate_number)
        ->call('verify')
        ->assertSee('Certificate revoked.')
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee('Jun 1, 2026')
        ->assertDontSee('Certificate not found.')
        ->assertDontSee('Internal revocation details');
});

it('audits public privacy boundaries', function () {
    $certificate = phase5PublicCertificateAuditCertificate([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now()->setDate(2026, 6, 1),
        'revocation_reason' => 'Private reason should not render',
    ]);

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee($certificate->certificate_number)
        ->assertSee('Audit Public Student')
        ->assertSee('Audit Public Course')
        ->assertSee('FLEXEE Corporate Finance Manufacturing Simulation')
        ->assertDontSee('audit-private-student-')
        ->assertDontSee($certificate->user_id)
        ->assertDontSee($certificate->enrollment_id)
        ->assertDontSee($certificate->course_id)
        ->assertDontSee((string) $certificate->firm_id)
        ->assertDontSee($certificate->id)
        ->assertDontSee('Audit Private Issuer')
        ->assertDontSee('audit-private-issuer-')
        ->assertDontSee('Audit Private Revoker')
        ->assertDontSee('audit-private-revoker-')
        ->assertDontSee('Audit Private Firm')
        ->assertDontSee('metadata')
        ->assertDontSee('pdf_path')
        ->assertDontSee('certificates/private-audit/certificate.pdf')
        ->assertDontSee('storage')
        ->assertDontSee('public_url')
        ->assertDontSee('signed_url')
        ->assertDontSee('download_url')
        ->assertDontSee('verification_url')
        ->assertDontSee('bs_cash')
        ->assertDontSee('cf_net_income')
        ->assertDontSee('Private reason should not render');
});

it('audits public verification side effects', function () {
    Mail::fake();
    Storage::fake('local');
    $certificate = phase5PublicCertificateAuditCertificate();
    $engineResult = EngineResult::factory()->create([
        'course_quarter_id' => $certificate->course_quarter_id,
        'firm_id' => $certificate->firm_id,
        'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0),
    ]);
    $originalCertificate = $certificate->fresh()->getAttributes();
    $originalEngineResult = $engineResult->fresh()->getAttributes();
    $certificateCount = Certificate::query()->count();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('Public verification must not run ManufacturingCFEngine.');
        }
    });

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee('Certificate verified.');

    Mail::assertNothingSent();

    expect(Certificate::query()->count())->toBe($certificateCount)
        ->and($certificate->fresh()->getAttributes())->toBe($originalCertificate)
        ->and($engineResult->fresh()->getAttributes())->toBe($originalEngineResult)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('matches builder privacy behavior for missing generated and revoked certificates', function () {
    $generated = phase5PublicCertificateAuditCertificate([
        'certificate_number' => 'FLEXEE-CF-PUBLIC-AUDIT-BUILDER-GENERATED',
        'status' => Certificate::STATUS_GENERATED,
    ]);
    $revoked = phase5PublicCertificateAuditCertificate([
        'certificate_number' => 'FLEXEE-CF-PUBLIC-AUDIT-BUILDER-REVOKED',
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now()->setDate(2026, 6, 2),
        'revocation_reason' => 'Hidden builder reason',
    ]);

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', 'FLEXEE-CF-PUBLIC-AUDIT-BUILDER-MISSING')
        ->call('verify')
        ->assertSee('Certificate not found.')
        ->assertDontSee('Audit Public Student');

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $generated->certificate_number)
        ->call('verify')
        ->assertSee('Certificate verified.')
        ->assertDontSee('audit-private-student-')
        ->assertDontSee('pdf_path');

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $revoked->certificate_number)
        ->call('verify')
        ->assertSee('Certificate revoked.')
        ->assertDontSee('Hidden builder reason')
        ->assertDontSee('pdf_path');
});
