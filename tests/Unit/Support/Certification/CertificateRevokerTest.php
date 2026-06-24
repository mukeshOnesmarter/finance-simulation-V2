<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use App\Support\Certification\CertificateRevoker;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function certificateRevokerUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificateRevokerScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificateRevokerCourse(string $name = 'Certificate Revoker Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => certificateRevokerScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function certificateRevokerAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
{
    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => $role,
        'added_at' => now(),
    ]);
}

function certificateRevokerQuarter(Course $course): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 2,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(4),
        'closed_at' => now()->subDays(2),
    ]);
}

function certificateRevokerFirm(Course $course): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'Revoker Firm',
    ]);
}

function certificateRevokerEnrollment(User $student, Course $course, Firm $firm): Enrollment
{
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

    return $enrollment;
}

function certificateRevokerCertificate(Course $course, ?User $issuer = null): Certificate
{
    $issuer ??= certificateRevokerUser(RoleName::FACULTY);
    $quarter = certificateRevokerQuarter($course);
    $firm = certificateRevokerFirm($course);
    $student = certificateRevokerUser(RoleName::STUDENT);
    $enrollment = certificateRevokerEnrollment($student, $course, $firm);

    return Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($course)
        ->forFirm($firm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create([
            'certificate_number' => 'FLEXEE-CF-REVOKER-'.$enrollment->id,
            'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
            'issued_at' => now()->subDay(),
        ]);
}

function certificateRevokerRevoke(Certificate $certificate, User $revokedBy, string $reason): array
{
    return app(CertificateRevoker::class)->revoke($certificate, $revokedBy, $reason);
}

it('revokes active certificate and sets audit fields', function () {
    $course = certificateRevokerCourse();
    $faculty = certificateRevokerUser(RoleName::FACULTY);
    certificateRevokerAssignFaculty($course, $faculty);
    $certificate = certificateRevokerCertificate($course);

    $result = certificateRevokerRevoke($certificate, $faculty, '  Academic review completed  ');
    $certificate->refresh();

    expect($result['revoked'])->toBeTrue()
        ->and($result['already_revoked'])->toBeFalse()
        ->and($certificate->status)->toBe(Certificate::STATUS_REVOKED)
        ->and($certificate->revoked_at)->not->toBeNull()
        ->and($certificate->revoked_by_user_id)->toBe($faculty->id)
        ->and($certificate->revocation_reason)->toBe('Academic review completed');
});

it('does not delete or duplicate certificates', function () {
    $course = certificateRevokerCourse();
    $faculty = certificateRevokerUser(RoleName::FACULTY);
    certificateRevokerAssignFaculty($course, $faculty);
    $certificate = certificateRevokerCertificate($course);

    certificateRevokerRevoke($certificate, $faculty, 'Valid reason');

    expect(Certificate::query()->count())->toBe(1)
        ->and(Certificate::query()->whereKey($certificate->id)->exists())->toBeTrue();
});

it('does not modify an already revoked certificate', function () {
    $course = certificateRevokerCourse();
    $faculty = certificateRevokerUser(RoleName::FACULTY);
    $firstRevoker = certificateRevokerUser(RoleName::FACULTY);
    certificateRevokerAssignFaculty($course, $faculty);
    certificateRevokerAssignFaculty($course, $firstRevoker, 'co');
    $certificate = certificateRevokerCertificate($course);
    certificateRevokerRevoke($certificate, $firstRevoker, 'Original reason');
    $original = [
        'status' => $certificate->fresh()->status,
        'revoked_at' => $certificate->fresh()->revoked_at?->toDateTimeString(),
        'revoked_by_user_id' => $certificate->fresh()->revoked_by_user_id,
        'revocation_reason' => $certificate->fresh()->revocation_reason,
    ];

    $result = certificateRevokerRevoke($certificate->fresh(), $faculty, 'Changed reason');

    $current = [
        'status' => $certificate->fresh()->status,
        'revoked_at' => $certificate->fresh()->revoked_at?->toDateTimeString(),
        'revoked_by_user_id' => $certificate->fresh()->revoked_by_user_id,
        'revocation_reason' => $certificate->fresh()->revocation_reason,
    ];

    expect($result['revoked'])->toBeFalse()
        ->and($result['already_revoked'])->toBeTrue()
        ->and($current)->toBe($original);
});

it('requires a reason and enforces max length', function () {
    $course = certificateRevokerCourse();
    $faculty = certificateRevokerUser(RoleName::FACULTY);
    certificateRevokerAssignFaculty($course, $faculty);
    $certificate = certificateRevokerCertificate($course);

    expect(fn () => certificateRevokerRevoke($certificate, $faculty, '   '))
        ->toThrow(ValidationException::class);

    expect(fn () => certificateRevokerRevoke($certificate, $faculty, str_repeat('a', 1001)))
        ->toThrow(ValidationException::class);
});

it('blocks unassigned faculty from another course', function () {
    $course = certificateRevokerCourse();
    $otherCourse = certificateRevokerCourse('Other Course');
    $faculty = certificateRevokerUser(RoleName::FACULTY);
    certificateRevokerAssignFaculty($otherCourse, $faculty);
    $certificate = certificateRevokerCertificate($course);

    expect(fn () => certificateRevokerRevoke($certificate, $faculty, 'Unauthorized attempt'))
        ->toThrow(AuthorizationException::class);
});

it('allows co-faculty to revoke', function () {
    $course = certificateRevokerCourse();
    $coFaculty = certificateRevokerUser(RoleName::FACULTY);
    certificateRevokerAssignFaculty($course, $coFaculty, 'co');
    $certificate = certificateRevokerCertificate($course);

    certificateRevokerRevoke($certificate, $coFaculty, 'Co-faculty review');

    expect($certificate->fresh()->status)->toBe(Certificate::STATUS_REVOKED)
        ->and($certificate->fresh()->revoked_by_user_id)->toBe($coFaculty->id);
});
