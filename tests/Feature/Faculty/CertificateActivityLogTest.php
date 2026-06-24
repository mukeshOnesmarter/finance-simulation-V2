<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\Certification\CertificateEmailSender;
use App\Support\Certification\CertificateIssuer;
use App\Support\Certification\CertificatePdfGenerator;
use App\Support\Certification\CertificateRevoker;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function certificateActivityLogUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificateActivityLogScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificateActivityLogFixture(): array
{
    $faculty = certificateActivityLogUser(RoleName::FACULTY);
    $student = certificateActivityLogUser(RoleName::STUDENT);
    $course = Course::factory()->create([
        'scenario_id' => certificateActivityLogScenario()->id,
        'name' => 'Certificate Activity Course',
        'state' => CourseState::ACTIVE,
        'primary_faculty_user_id' => $faculty->id,
    ]);

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);

    $quarter = CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 4,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(6),
        'closed_at' => now()->subDays(4),
    ]);
    $firm = Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'Certificate Activity Firm',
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

    $engineResult = EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0),
            'generated_at' => now()->subDay(),
        ]);

    return compact('faculty', 'student', 'course', 'quarter', 'firm', 'enrollment', 'engineResult');
}

function latestCertificateActivity(string $description): Activity
{
    return Activity::query()
        ->where('log_name', 'certificate')
        ->where('description', $description)
        ->latest('id')
        ->firstOrFail();
}

it('logs certificate issuance with safe properties for each new certificate', function () {
    ['faculty' => $faculty, 'course' => $course, 'enrollment' => $enrollment, 'firm' => $firm, 'quarter' => $quarter] = certificateActivityLogFixture();

    $result = app(CertificateIssuer::class)->issue($course, $faculty);
    $certificate = $result['certificates']->first();

    $activity = latestCertificateActivity('certificate_issued');

    expect($result['issued_count'])->toBe(1)
        ->and($activity->event)->toBe('certificate_issued')
        ->and($activity->subject->is($certificate))->toBeTrue()
        ->and($activity->causer->is($faculty))->toBeTrue()
        ->and($activity->properties->get('certificate_id'))->toBe($certificate->id)
        ->and($activity->properties->get('certificate_number'))->toBe($certificate->certificate_number)
        ->and($activity->properties->get('course_id'))->toBe($course->id)
        ->and($activity->properties->get('enrollment_id'))->toBe($enrollment->id)
        ->and($activity->properties->get('user_id'))->toBe($enrollment->user_id)
        ->and($activity->properties->get('firm_id'))->toBe($firm->id)
        ->and($activity->properties->get('course_quarter_id'))->toBe($quarter->id)
        ->and($activity->properties->get('source'))->toBe('faculty_certification_readiness');
});

it('does not create duplicate issuance logs for already-issued certificates', function () {
    ['faculty' => $faculty, 'course' => $course] = certificateActivityLogFixture();
    $issuer = app(CertificateIssuer::class);

    $issuer->issue($course, $faculty);
    $issuer->issue($course, $faculty);

    expect(Certificate::query()->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'certificate')->where('description', 'certificate_issued')->count())->toBe(1);
});

it('logs PDF generation with safe relative path properties', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course] = certificateActivityLogFixture();
    $certificate = app(CertificateIssuer::class)->issue($course, $faculty)['certificates']->first();

    $result = app(CertificatePdfGenerator::class)->generate($certificate, $faculty);
    $activity = latestCertificateActivity('certificate_pdf_generated');
    $propertiesJson = $activity->properties->toJson();

    expect($result['certificate']->status)->toBe(Certificate::STATUS_GENERATED)
        ->and($activity->event)->toBe('certificate_pdf_generated')
        ->and($activity->subject->is($certificate))->toBeTrue()
        ->and($activity->causer->is($faculty))->toBeTrue()
        ->and($activity->properties->get('certificate_id'))->toBe($certificate->id)
        ->and($activity->properties->get('certificate_number'))->toBe($certificate->certificate_number)
        ->and($activity->properties->get('course_id'))->toBe($certificate->course_id)
        ->and($activity->properties->get('user_id'))->toBe($certificate->user_id)
        ->and($activity->properties->get('pdf_path'))->toBe('certificates/'.$certificate->id.'/certificate.pdf')
        ->and($activity->properties->get('pdf_generated_by_user_id'))->toBe($faculty->id)
        ->and($activity->properties->get('source'))->toBe('faculty_certificate_preview')
        ->and($propertiesJson)->not->toContain('public_url')
        ->and($propertiesJson)->not->toContain('signed_url')
        ->and($propertiesJson)->not->toContain('download_url')
        ->and($propertiesJson)->not->toContain('file_system_absolute_path')
        ->and($propertiesJson)->not->toContain('C:\\');
});

it('logs repeated PDF generation as new audit events without duplicating certificate rows', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course] = certificateActivityLogFixture();
    $certificate = app(CertificateIssuer::class)->issue($course, $faculty)['certificates']->first();
    $generator = app(CertificatePdfGenerator::class);

    $generator->generate($certificate, $faculty);
    $generator->generate($certificate->fresh(), $faculty);

    expect(Certificate::query()->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'certificate')->where('description', 'certificate_pdf_generated')->count())->toBe(2);
});

it('logs successful certificate email delivery with safe properties', function () {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course] = certificateActivityLogFixture();
    $certificate = app(CertificateIssuer::class)->issue($course, $faculty)['certificates']->first();
    app(CertificatePdfGenerator::class)->generate($certificate, $faculty);

    app(CertificateEmailSender::class)->send($certificate->fresh(), $faculty);
    $activity = latestCertificateActivity('certificate_email_sent');
    $propertiesJson = $activity->properties->toJson();

    expect($activity->event)->toBe('certificate_email_sent')
        ->and($activity->subject->is($certificate))->toBeTrue()
        ->and($activity->causer->is($faculty))->toBeTrue()
        ->and($activity->properties->get('certificate_id'))->toBe($certificate->id)
        ->and($activity->properties->get('certificate_number'))->toBe($certificate->certificate_number)
        ->and($activity->properties->get('course_id'))->toBe($certificate->course_id)
        ->and($activity->properties->get('user_id'))->toBe($certificate->user_id)
        ->and($activity->properties->get('email_sent_to'))->toBe($student->email)
        ->and($activity->properties->get('email_sent_by_user_id'))->toBe($faculty->id)
        ->and($activity->properties->get('source'))->toBe('faculty_certificate_preview')
        ->and($propertiesJson)->not->toContain('attachment')
        ->and($propertiesJson)->not->toContain('%PDF')
        ->and($propertiesJson)->not->toContain('MAIL_PASSWORD')
        ->and($propertiesJson)->not->toContain('public_url')
        ->and($propertiesJson)->not->toContain('signed_url')
        ->and($propertiesJson)->not->toContain('C:\\');
});

it('logs certificate revocation with reason', function () {
    ['faculty' => $faculty, 'course' => $course] = certificateActivityLogFixture();
    $certificate = app(CertificateIssuer::class)->issue($course, $faculty)['certificates']->first();

    app(CertificateRevoker::class)->revoke($certificate, $faculty, 'Faculty audit reason');
    $activity = latestCertificateActivity('certificate_revoked');

    expect($certificate->fresh()->status)->toBe(Certificate::STATUS_REVOKED)
        ->and($activity->event)->toBe('certificate_revoked')
        ->and($activity->subject->is($certificate))->toBeTrue()
        ->and($activity->causer->is($faculty))->toBeTrue()
        ->and($activity->properties->get('certificate_id'))->toBe($certificate->id)
        ->and($activity->properties->get('certificate_number'))->toBe($certificate->certificate_number)
        ->and($activity->properties->get('course_id'))->toBe($certificate->course_id)
        ->and($activity->properties->get('user_id'))->toBe($certificate->user_id)
        ->and($activity->properties->get('revoked_by_user_id'))->toBe($faculty->id)
        ->and($activity->properties->get('revocation_reason'))->toBe('Faculty audit reason')
        ->and($activity->properties->get('source'))->toBe('faculty_certificate_management');
});

it('does not log no-op repeated revocation', function () {
    ['faculty' => $faculty, 'course' => $course] = certificateActivityLogFixture();
    $certificate = app(CertificateIssuer::class)->issue($course, $faculty)['certificates']->first();
    $revoker = app(CertificateRevoker::class);

    $revoker->revoke($certificate, $faculty, 'First revocation');
    $revoker->revoke($certificate->fresh(), $faculty, 'Second revocation');

    expect(Activity::query()->where('log_name', 'certificate')->where('description', 'certificate_revoked')->count())->toBe(1);
});

it('does not run the engine or mutate engine results while logging certificate actions', function () {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course, 'engineResult' => $engineResult] = certificateActivityLogFixture();
    $originalEngineResult = $engineResult->fresh()->getAttributes();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('Certificate activity logging must not run the engine.');
        }
    });

    $certificate = app(CertificateIssuer::class)->issue($course, $faculty)['certificates']->first();
    app(CertificatePdfGenerator::class)->generate($certificate, $faculty);
    app(CertificateEmailSender::class)->send($certificate->fresh(), $faculty);
    app(CertificateRevoker::class)->revoke($certificate->fresh(), $faculty, 'No engine side effects');

    expect($engineResult->fresh()->getAttributes())->toBe($originalEngineResult)
        ->and(Activity::query()->where('log_name', 'certificate')->count())->toBe(4);
});
