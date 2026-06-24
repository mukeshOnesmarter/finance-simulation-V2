<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Mail\CertificateGeneratedMail;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use App\Support\Certification\CertificateEmailSender;
use App\Support\Certification\CertificatePdfGenerator;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function certificateStorageConfigUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificateStorageConfigScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificateStorageConfigCertificate(array $attributes = []): Certificate
{
    $student = certificateStorageConfigUser(RoleName::STUDENT);
    $issuer = certificateStorageConfigUser(RoleName::FACULTY);
    $course = Course::factory()->create([
        'scenario_id' => certificateStorageConfigScenario()->id,
        'name' => 'Storage Strategy Course',
        'state' => CourseState::ACTIVE,
    ]);
    $quarter = CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 4,
        'state' => CourseQuarterState::CLOSED,
    ]);
    $firm = Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'Storage Strategy Firm',
    ]);
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);

    FirmTeamMember::factory()->for($firm)->for($student)->create([
        'active' => true,
        'removed_at' => null,
    ]);

    return Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($course)
        ->forFirm($firm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-STORAGE-'.substr($enrollment->id, 0, 8),
            'status' => Certificate::STATUS_GENERATED,
            'issued_at' => now()->subDay(),
            'metadata' => [],
        ], $attributes));
}

it('defaults certificate storage to the local disk and certificates prefix', function () {
    expect(config('certificates.disk'))->toBe('local')
        ->and(config('certificates.path_prefix'))->toBe('certificates');
});

it('keeps the generated certificate path deterministic by default', function () {
    Storage::fake('local');
    $certificate = certificateStorageConfigCertificate([
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ]);

    $result = app(CertificatePdfGenerator::class)->generate($certificate, certificateStorageConfigUser(RoleName::FACULTY));
    $expectedPath = 'certificates/'.$certificate->id.'/certificate.pdf';

    expect($result['path'])->toBe($expectedPath)
        ->and($certificate->fresh()->metadata['pdf_path'])->toBe($expectedPath)
        ->and(Storage::disk('local')->exists($expectedPath))->toBeTrue();
});

it('writes generated PDFs to the configured certificate disk and prefix', function () {
    config([
        'certificates.disk' => 'certificate_private',
        'certificates.path_prefix' => 'private-certificates',
    ]);
    Storage::fake('certificate_private');
    Storage::fake('local');
    $certificate = certificateStorageConfigCertificate([
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ]);

    $result = app(CertificatePdfGenerator::class)->generate($certificate, certificateStorageConfigUser(RoleName::FACULTY));
    $expectedPath = 'private-certificates/'.$certificate->id.'/certificate.pdf';

    expect($result['path'])->toBe($expectedPath)
        ->and($certificate->fresh()->metadata['pdf_path'])->toBe($expectedPath)
        ->and(Storage::disk('certificate_private')->exists($expectedPath))->toBeTrue()
        ->and(Storage::disk('local')->exists($expectedPath))->toBeFalse();
});

it('downloads certificates from the configured certificate disk', function () {
    config(['certificates.disk' => 'certificate_private']);
    Storage::fake('certificate_private');
    Storage::fake('local');
    $certificate = certificateStorageConfigCertificate([
        'metadata' => [
            'pdf_path' => 'certificates/configured-download/certificate.pdf',
            'pdf_generated_at' => now()->subHour()->toDateTimeString(),
            'pdf_generated_by_user_id' => User::factory()->create()->id,
        ],
    ]);
    Storage::disk('certificate_private')->put($certificate->metadata['pdf_path'], '%PDF-1.4 configured disk certificate');

    $this->actingAs($certificate->user)
        ->get(route('student.certificate.download'))
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=certificate-'.$certificate->certificate_number.'.pdf');
});

it('sends email with an attachment from the configured certificate disk', function () {
    Mail::fake();
    config(['certificates.disk' => 'certificate_private']);
    Storage::fake('certificate_private');
    Storage::fake('local');
    $certificate = certificateStorageConfigCertificate([
        'metadata' => [
            'pdf_path' => 'certificates/configured-email/certificate.pdf',
            'pdf_generated_at' => now()->subHour()->toDateTimeString(),
            'pdf_generated_by_user_id' => User::factory()->create()->id,
        ],
    ]);
    Storage::disk('certificate_private')->put($certificate->metadata['pdf_path'], '%PDF-1.4 configured email certificate');

    app(CertificateEmailSender::class)->send($certificate, certificateStorageConfigUser(RoleName::FACULTY));

    Mail::assertSent(CertificateGeneratedMail::class, function (CertificateGeneratedMail $mail) use ($certificate) {
        return $mail->hasTo($certificate->user->email)
            && $mail->attachments() !== [];
    });
});

it('does not add public or signed URL metadata when using configured storage', function () {
    config(['certificates.disk' => 'certificate_private']);
    Storage::fake('certificate_private');
    $certificate = certificateStorageConfigCertificate([
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ]);

    app(CertificatePdfGenerator::class)->generate($certificate, certificateStorageConfigUser(RoleName::FACULTY));

    expect($certificate->fresh()->metadata)->toHaveKey('pdf_path')
        ->not->toHaveKey('public_url')
        ->not->toHaveKey('signed_url')
        ->not->toHaveKey('download_url')
        ->not->toHaveKey('verification_url');
});
