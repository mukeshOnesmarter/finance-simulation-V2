<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificateManagement;
use App\Livewire\Faculty\Courses\CertificationReadiness;
use App\Livewire\Faculty\Courses\CourseShow;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function certificateManagementUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificateManagementScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificateManagementCourse(string $name = 'Certificate Management Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => certificateManagementScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function certificateManagementAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
{
    if ($role === 'primary') {
        $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();
    }

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => $role,
        'added_at' => now(),
    ]);
}

function certificateManagementQuarter(Course $course, int $quarterNumber = 3): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(4),
        'closed_at' => now()->subDays(2),
    ]);
}

function certificateManagementFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function certificateManagementEnrollment(User $student, Course $course, Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => $state,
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

function certificateManagementCertificate(Enrollment $enrollment, CourseQuarter $quarter, User $issuer, array $attributes = []): Certificate
{
    return Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($enrollment->course)
        ->forFirm($enrollment->assignedFirm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-MGMT-'.substr($enrollment->id, 0, 8),
            'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
            'issued_at' => now()->subDay()->setTime(10, 20),
            'metadata' => ['source' => 'test'],
        ], $attributes));
}

function certificateManagementFixture(string $role = 'primary'): array
{
    $faculty = certificateManagementUser(RoleName::FACULTY);
    $issuer = certificateManagementUser(RoleName::FACULTY);
    $course = certificateManagementCourse();
    $quarter = certificateManagementQuarter($course, 4);
    $firm = certificateManagementFirm($course, 1, 'Certificate Management Firm');
    $student = certificateManagementUser(RoleName::STUDENT);
    $enrollment = certificateManagementEnrollment($student, $course, $firm);
    certificateManagementAssignFaculty($course, $faculty, $role);
    $certificate = certificateManagementCertificate($enrollment, $quarter, $issuer);

    return compact('faculty', 'issuer', 'course', 'quarter', 'firm', 'student', 'enrollment', 'certificate');
}

it('allows assigned faculty and co-faculty to view certificate records', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificateManagementFixture($role);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Issued certificate records')
        ->assertSee($certificate->certificate_number);
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = certificateManagementUser($role);
    ['course' => $course] = certificateManagementFixture();

    $this->actingAs($user)
        ->get(route('faculty.courses.certificates', $course))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('shows empty state when no certificates exist', function () {
    $faculty = certificateManagementUser(RoleName::FACULTY);
    $course = certificateManagementCourse('Empty Certificate Management Course');
    certificateManagementAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee('No certificate records have been issued yet.')
        ->assertSee('Certification Readiness');
});

it('lists certificate student firm status issued and issuer details', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate, 'student' => $student, 'firm' => $firm, 'issuer' => $issuer] = certificateManagementFixture();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee($certificate->certificate_number)
        ->assertSee($student->name)
        ->assertSee($student->email)
        ->assertSee(EnrollmentState::ASSIGNED->value)
        ->assertSee($firm->name)
        ->assertSee('Q4')
        ->assertSee(Certificate::STATUS_ISSUED_PENDING_GENERATION)
        ->assertSee($certificate->issued_at->format('Y-m-d H:i'))
        ->assertSee($issuer->name);
});

it('shows status counts', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'issuer' => $issuer] = certificateManagementFixture();
    $generatedFirm = certificateManagementFirm($course, 2, 'Generated Firm');
    $revokedFirm = certificateManagementFirm($course, 3, 'Revoked Firm');
    $generatedEnrollment = certificateManagementEnrollment(certificateManagementUser(RoleName::STUDENT), $course, $generatedFirm);
    $revokedEnrollment = certificateManagementEnrollment(certificateManagementUser(RoleName::STUDENT), $course, $revokedFirm);
    certificateManagementCertificate($generatedEnrollment, $quarter, $issuer, [
        'certificate_number' => 'FLEXEE-CF-GENERATED',
        'status' => Certificate::STATUS_GENERATED,
    ]);
    certificateManagementCertificate($revokedEnrollment, $quarter, $issuer, [
        'certificate_number' => 'FLEXEE-CF-REVOKED',
        'status' => Certificate::STATUS_REVOKED,
    ]);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee('Pending generation')
        ->assertSee('Generated')
        ->assertSee('Revoked')
        ->assertSee('1');
});

it('shows revoked certificate details', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificateManagementFixture();
    $revoker = certificateManagementUser(RoleName::FACULTY);
    $certificate->forceFill([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now()->subHours(3)->setMinute(30),
        'revoked_by_user_id' => $revoker->id,
        'revocation_reason' => 'Academic integrity review',
    ])->save();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee(now()->subHours(3)->setMinute(30)->format('Y-m-d H:i'))
        ->assertSee($revoker->name)
        ->assertSee('Academic integrity review');
});

it('only lists certificates for the course', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $ownCertificate] = certificateManagementFixture();
    $otherCourse = certificateManagementCourse('Other Certificate Course');
    $otherQuarter = certificateManagementQuarter($otherCourse, 2);
    $otherFirm = certificateManagementFirm($otherCourse, 1, 'Other Certificate Firm');
    $otherEnrollment = certificateManagementEnrollment(certificateManagementUser(RoleName::STUDENT), $otherCourse, $otherFirm);
    certificateManagementCertificate($otherEnrollment, $otherQuarter, certificateManagementUser(RoleName::FACULTY), [
        'certificate_number' => 'FLEXEE-CF-OTHER-COURSE',
    ]);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee($ownCertificate->certificate_number)
        ->assertDontSee('FLEXEE-CF-OTHER-COURSE')
        ->assertDontSee('Other Certificate Course')
        ->assertDontSee('Other Certificate Firm');
});

it('links from certificate management readiness and course pages', function () {
    ['faculty' => $faculty, 'course' => $course] = certificateManagementFixture();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certificates', $course))
        ->assertOk()
        ->assertSee('Certification Readiness')
        ->assertSee(route('faculty.courses.certification-readiness', $course), false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certification-readiness', $course))
        ->assertOk()
        ->assertSee('View Certificate Records')
        ->assertSee(route('faculty.courses.certificates', $course), false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $course))
        ->assertOk()
        ->assertSee('Certificate Records')
        ->assertSee(route('faculty.courses.certificates', $course), false);
});

it('does not create or modify certificate rows when viewed', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificateManagementFixture();
    $original = $certificate->fresh()->getAttributes();
    $count = Certificate::query()->count();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee('Issued certificate records');

    expect(Certificate::query()->count())->toBe($count)
        ->and($certificate->fresh()->getAttributes())->toBe($original);
});

it('does not run ManufacturingCFEngine when viewed', function () {
    ['faculty' => $faculty, 'course' => $course] = certificateManagementFixture();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('certificate management must not run the engine');
        }
    });

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee('Issued certificate records');
});

it('has no pdf download email routes or action buttons', function () {
    ['faculty' => $faculty, 'course' => $course] = certificateManagementFixture();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certificates', $course))
        ->assertOk()
        ->assertDontSee('Download Certificate')
        ->assertDontSee('Generate PDF')
        ->assertDontSee('Email Certificate')
        ->assertDontSee('Download Certificate')
        ->assertDontSee('Generate PDF')
        ->assertDontSee('Email Certificate')
        ->assertDontSee('wire:click="generate', false)
        ->assertDontSee('wire:click="email', false);

    expect(Route::has('faculty.courses.certificates.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.download'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.email'))->toBeFalse()
        ->and(Route::has('student.certificate.download'))->toBeTrue()
        ->and(Route::has('student.certificates.download'))->toBeFalse();
});
