<?php

use App\Livewire\Public\CertificateVerification;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

function publicCertificatePageCertificate(array $attributes = []): Certificate
{
    $student = User::factory()->create([
        'name' => 'Verified Public Student',
        'email' => 'hidden-student@example.test',
    ]);
    $issuer = User::factory()->create([
        'name' => 'Hidden Issuer',
        'email' => 'hidden-issuer@example.test',
    ]);
    $revoker = User::factory()->create([
        'name' => 'Hidden Revoker',
        'email' => 'hidden-revoker@example.test',
    ]);
    $course = Course::factory()->create([
        'name' => 'Verified Public Course',
    ]);
    $firm = Firm::factory()->for($course)->create([
        'name' => 'Hidden Firm',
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
            'certificate_number' => 'FLEXEE-CF-PUBLIC-PAGE-123',
            'status' => Certificate::STATUS_GENERATED,
            'issued_at' => now()->setDate(2026, 3, 12)->setTime(9, 0),
            'revoked_at' => null,
            'revocation_reason' => null,
            'metadata' => [
                'pdf_path' => 'certificates/hidden/certificate.pdf',
                'public_url' => 'https://example.test/public',
                'signed_url' => 'https://example.test/signed',
                'download_url' => 'https://example.test/download',
                'verification_url' => 'https://example.test/verify',
                'engine_field' => 'is_p1_rev',
            ],
        ], $attributes));
}

it('exposes a public unauthenticated route with throttle middleware', function () {
    expect(Route::has('public.certificates.verify'))->toBeTrue();

    $route = Route::getRoutes()->getByName('public.certificates.verify');

    expect($route?->gatherMiddleware())->toContain('throttle:10,1');

    $this->get(route('public.certificates.verify'))
        ->assertOk()
        ->assertSee('Verify Certificate')
        ->assertSee('Certificate number')
        ->assertDontSee('Log in');
});

it('requires a certificate number before lookup', function () {
    Livewire::test(CertificateVerification::class)
        ->call('verify')
        ->assertHasErrors(['certificateNumber' => 'required']);
});

it('verifies generated certificates by exact certificate number', function () {
    $certificate = publicCertificatePageCertificate();

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee('Certificate verified.')
        ->assertSee($certificate->certificate_number)
        ->assertSee(Certificate::STATUS_GENERATED)
        ->assertSee('Mar 12, 2026')
        ->assertSee('FLEXEE Corporate Finance Manufacturing Simulation')
        ->assertSee('Verified Public Student')
        ->assertSee('Verified Public Course');
});

it('trims whitespace around exact certificate numbers', function () {
    $certificate = publicCertificatePageCertificate();

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', '  '.$certificate->certificate_number.'  ')
        ->call('verify')
        ->assertSet('certificateNumber', $certificate->certificate_number)
        ->assertSee('Certificate verified.');
});

it('treats issued pending generation certificates as valid', function () {
    $certificate = publicCertificatePageCertificate([
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ]);

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee('Certificate verified.')
        ->assertSee(Certificate::STATUS_ISSUED_PENDING_GENERATION);
});

it('shows revoked certificates as revoked rather than not found', function () {
    $certificate = publicCertificatePageCertificate([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now()->setDate(2026, 4, 4)->setTime(12, 30),
        'revocation_reason' => 'Private revocation reason',
    ]);

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee('Certificate revoked.')
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee('Apr 4, 2026')
        ->assertDontSee('Certificate not found.')
        ->assertDontSee('Private revocation reason');
});

it('returns a safe not found result without partial fuzzy or lowercase matching', function () {
    $certificate = publicCertificatePageCertificate();

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', substr($certificate->certificate_number, 0, -4))
        ->call('verify')
        ->assertSee('Certificate not found.')
        ->assertDontSee('Certificate verified.');

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', strtolower($certificate->certificate_number))
        ->call('verify')
        ->assertSee('Certificate not found.')
        ->assertDontSee('Certificate verified.');
});

it('does not expose private certificate data on public results', function () {
    $certificate = publicCertificatePageCertificate();

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee('Certificate verified.')
        ->assertDontSee('hidden-student@example.test')
        ->assertDontSee('hidden-issuer@example.test')
        ->assertDontSee('Hidden Firm')
        ->assertDontSee('Hidden Issuer')
        ->assertDontSee('Hidden Revoker')
        ->assertDontSee($certificate->id)
        ->assertDontSee($certificate->user_id)
        ->assertDontSee($certificate->enrollment_id)
        ->assertDontSee($certificate->course_id)
        ->assertDontSee((string) $certificate->firm_id)
        ->assertDontSee('metadata')
        ->assertDontSee('pdf_path')
        ->assertDontSee('certificates/hidden/certificate.pdf')
        ->assertDontSee('download_url')
        ->assertDontSee('public_url')
        ->assertDontSee('signed_url')
        ->assertDontSee('verification_url')
        ->assertDontSee('https://example.test')
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('EngineResult')
        ->assertDontSee('financial statement');
});

it('does not mutate certificates or run the engine', function () {
    $certificate = publicCertificatePageCertificate();
    $original = $certificate->fresh()->getAttributes();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('Public certificate verification must not run the engine.');
        }
    });

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee('Certificate verified.');

    expect($certificate->fresh()->getAttributes())->toBe($original);
});

it('does not add certificate list email public download or generation routes', function () {
    expect(Route::has('student.certificate.download'))->toBeTrue()
        ->and(Route::has('public.certificates.download'))->toBeFalse()
        ->and(Route::has('public.certificates.index'))->toBeFalse()
        ->and(Route::has('public.certificates.search'))->toBeFalse()
        ->and(Route::has('public.certificates.email'))->toBeFalse()
        ->and(Route::has('public.certificates.generate'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.bulk-generate'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.bulk-email'))->toBeFalse();
});
