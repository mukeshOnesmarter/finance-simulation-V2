<?php

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\User;
use App\Support\Certification\PublicCertificateVerificationDataBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function publicCertificateVerificationCertificate(array $attributes = []): Certificate
{
    $student = User::factory()->create([
        'name' => 'Public Verification Student',
        'email' => 'private-student@example.test',
    ]);
    $issuer = User::factory()->create([
        'name' => 'Private Issuer',
        'email' => 'private-issuer@example.test',
    ]);
    $revoker = User::factory()->create([
        'name' => 'Private Revoker',
        'email' => 'private-revoker@example.test',
    ]);
    $course = Course::factory()->create([
        'name' => 'Public Verification Course',
    ]);
    $firm = Firm::factory()->for($course)->create([
        'name' => 'Private Firm Name',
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
            'certificate_number' => 'FLEXEE-CF-PUBLIC-123456',
            'status' => Certificate::STATUS_GENERATED,
            'issued_at' => now()->setDate(2026, 5, 20)->setTime(10, 0),
            'revoked_at' => null,
            'revocation_reason' => null,
            'metadata' => [
                'pdf_path' => 'certificates/private/certificate.pdf',
                'public_url' => 'https://example.test/public',
                'signed_url' => 'https://example.test/signed',
                'download_url' => 'https://example.test/download',
                'verification_url' => 'https://example.test/verify',
                'file_system_absolute_path' => 'C:\\private\\certificate.pdf',
                'internal_note' => 'private metadata',
            ],
        ], $attributes));
}

function publicCertificateVerificationBuild(?Certificate $certificate, ?string $searchedCertificateNumber = null): array
{
    return app(PublicCertificateVerificationDataBuilder::class)->build($certificate, $searchedCertificateNumber);
}

it('returns not found data when certificate is null', function () {
    $data = publicCertificateVerificationBuild(null);

    expect($data)->toBe([
        'status' => 'not_found',
        'certificate_number' => null,
        'certificate_status' => null,
        'issued_date_display' => null,
        'revoked_date_display' => null,
        'program_title' => 'FLEXEE Corporate Finance Manufacturing Simulation',
        'student_display_name' => null,
        'course_display_name' => null,
    ]);
});

it('echoes searched certificate number in not found response', function () {
    $data = publicCertificateVerificationBuild(null, 'FLEXEE-CF-NOT-FOUND');

    expect($data['status'])->toBe('not_found')
        ->and($data['certificate_number'])->toBe('FLEXEE-CF-NOT-FOUND');
});

it('returns valid for issued pending generation certificates', function () {
    $certificate = publicCertificateVerificationCertificate([
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ]);

    $data = publicCertificateVerificationBuild($certificate);

    expect($data['status'])->toBe('valid')
        ->and($data['certificate_status'])->toBe(Certificate::STATUS_ISSUED_PENDING_GENERATION);
});

it('returns valid for generated certificates without requiring a PDF file', function () {
    $certificate = publicCertificateVerificationCertificate([
        'status' => Certificate::STATUS_GENERATED,
        'metadata' => [],
    ]);

    $data = publicCertificateVerificationBuild($certificate);

    expect($data['status'])->toBe('valid')
        ->and($data['certificate_status'])->toBe(Certificate::STATUS_GENERATED);
});

it('returns revoked for revoked certificates rather than not found', function () {
    $certificate = publicCertificateVerificationCertificate([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now()->setDate(2026, 5, 28)->setTime(9, 30),
        'revocation_reason' => 'Private reason',
    ]);

    $data = publicCertificateVerificationBuild($certificate);

    expect($data['status'])->toBe('revoked')
        ->and($data['status'])->not->toBe('not_found')
        ->and($data['certificate_status'])->toBe(Certificate::STATUS_REVOKED);
});

it('formats issued and revoked dates safely', function () {
    $certificate = publicCertificateVerificationCertificate([
        'status' => Certificate::STATUS_REVOKED,
        'issued_at' => now()->setDate(2026, 1, 7)->setTime(8, 15),
        'revoked_at' => now()->setDate(2026, 2, 9)->setTime(18, 45),
    ]);

    $data = publicCertificateVerificationBuild($certificate);

    expect($data['issued_date_display'])->toBe('Jan 7, 2026')
        ->and($data['revoked_date_display'])->toBe('Feb 9, 2026');
});

it('includes approved public display names only', function () {
    $certificate = publicCertificateVerificationCertificate();

    $data = publicCertificateVerificationBuild($certificate);

    expect($data['student_display_name'])->toBe('Public Verification Student')
        ->and($data['course_display_name'])->toBe('Public Verification Course')
        ->and($data['program_title'])->toBe('FLEXEE Corporate Finance Manufacturing Simulation');
});

it('does not expose private fields metadata urls ids firm or issuer data', function () {
    $certificate = publicCertificateVerificationCertificate();

    $data = publicCertificateVerificationBuild($certificate);
    $json = json_encode($data);

    expect($data)->not->toHaveKeys([
        'email',
        'student_email',
        'user_id',
        'enrollment_id',
        'course_id',
        'firm_id',
        'id',
        'certificate_id',
        'firm_name',
        'issuer',
        'issued_by',
        'revoked_by',
        'metadata',
        'pdf_path',
        'public_url',
        'signed_url',
        'download_url',
        'verification_url',
        'storage_path',
        'file_system_absolute_path',
        'revocation_reason',
    ])
        ->and($json)->not->toContain('private-student@example.test')
        ->and($json)->not->toContain('Private Firm Name')
        ->and($json)->not->toContain('Private Issuer')
        ->and($json)->not->toContain('Private Revoker')
        ->and($json)->not->toContain('certificates/private/certificate.pdf')
        ->and($json)->not->toContain('https://example.test')
        ->and($json)->not->toContain($certificate->id)
        ->and($json)->not->toContain($certificate->user_id)
        ->and($json)->not->toContain($certificate->enrollment_id)
        ->and($json)->not->toContain($certificate->course_id)
        ->and($json)->not->toContain((string) $certificate->firm_id);
});

it('does not mutate certificate row', function () {
    $certificate = publicCertificateVerificationCertificate();
    $original = $certificate->fresh()->getAttributes();

    publicCertificateVerificationBuild($certificate);

    expect($certificate->fresh()->getAttributes())->toBe($original);
});
