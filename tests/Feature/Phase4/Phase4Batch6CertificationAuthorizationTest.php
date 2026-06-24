<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificateManagement;
use App\Livewire\Faculty\Courses\CertificationReadiness;
use App\Livewire\Student\Certificates\CertificateStatus;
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

function phase4Batch6AuthUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase4Batch6AuthScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase4Batch6AuthCourse(string $name = 'Phase 4 Batch 6 Auth Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => phase4Batch6AuthScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function phase4Batch6AuthAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
{
    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => $role,
        'added_at' => now(),
    ]);
}

function phase4Batch6AuthQuarter(Course $course, int $quarterNumber = 4): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(5),
        'closed_at' => now()->subDays(3),
    ]);
}

function phase4Batch6AuthFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function phase4Batch6AuthEnrollment(User $student, Course $course, Firm $firm): Enrollment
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

function phase4Batch6AuthResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0),
            'generated_at' => now()->subDays(2),
        ]);
}

function phase4Batch6AuthCertificate(Enrollment $enrollment, CourseQuarter $quarter, User $issuer): Certificate
{
    return Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($enrollment->course)
        ->forFirm($enrollment->assignedFirm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create([
            'certificate_number' => 'FLEXEE-CF-AUTH-'.$enrollment->id,
            'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
            'issued_at' => now()->subDay(),
        ]);
}

function phase4Batch6AuthFixture(): array
{
    $faculty = phase4Batch6AuthUser(RoleName::FACULTY);
    $coFaculty = phase4Batch6AuthUser(RoleName::FACULTY);
    $course = phase4Batch6AuthCourse();
    $quarter = phase4Batch6AuthQuarter($course);
    $firm = phase4Batch6AuthFirm($course, 1, 'Authorization Firm');
    $student = phase4Batch6AuthUser(RoleName::STUDENT);
    $enrollment = phase4Batch6AuthEnrollment($student, $course, $firm);
    phase4Batch6AuthAssignFaculty($course, $faculty);
    phase4Batch6AuthAssignFaculty($course, $coFaculty, 'co');
    phase4Batch6AuthResult($quarter, $firm);
    $certificate = phase4Batch6AuthCertificate($enrollment, $quarter, $faculty);

    return compact('faculty', 'coFaculty', 'course', 'quarter', 'firm', 'student', 'enrollment', 'certificate');
}

it('allows assigned faculty and co-faculty through faculty certification pages and actions', function (string $role) {
    $fixture = phase4Batch6AuthFixture();
    $actor = $role === 'co' ? $fixture['coFaculty'] : $fixture['faculty'];

    Livewire::actingAs($actor)
        ->test(CertificationReadiness::class, ['course' => $fixture['course']])
        ->assertOk()
        ->call('issueCertificates');

    Livewire::actingAs($actor)
        ->test(CertificateManagement::class, ['course' => $fixture['course']])
        ->assertOk()
        ->call('beginRevocation', $fixture['certificate']->id)
        ->set('revocationReason', 'Authorized actor')
        ->call('revokeCertificate')
        ->assertSee('Certificate revoked successfully.');
})->with(['primary', 'co']);

it('denies unassigned faculty another-course faculty students and admin-only users', function () {
    ['course' => $course] = phase4Batch6AuthFixture();
    $otherCourse = phase4Batch6AuthCourse('Other Faculty Course');
    $otherFaculty = phase4Batch6AuthUser(RoleName::FACULTY);
    phase4Batch6AuthAssignFaculty($otherCourse, $otherFaculty);

    foreach ([phase4Batch6AuthUser(RoleName::FACULTY), $otherFaculty, phase4Batch6AuthUser(RoleName::STUDENT), phase4Batch6AuthUser(RoleName::ADMIN)] as $user) {
        $this->actingAs($user)
            ->get(route('faculty.courses.certification-readiness', $course))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('faculty.courses.certificates', $course))
            ->assertForbidden();
    }
});

it('keeps student certificate status scoped to the authenticated student', function () {
    ['student' => $student, 'certificate' => $ownCertificate] = phase4Batch6AuthFixture();
    $otherCourse = phase4Batch6AuthCourse('Other Batch 6 Auth Course');
    $otherQuarter = phase4Batch6AuthQuarter($otherCourse, 8);
    $otherFirm = phase4Batch6AuthFirm($otherCourse, 2, 'Other Batch 6 Auth Firm');
    $otherStudent = phase4Batch6AuthUser(RoleName::STUDENT);
    $otherIssuer = phase4Batch6AuthUser(RoleName::FACULTY);
    $otherEnrollment = phase4Batch6AuthEnrollment($otherStudent, $otherCourse, $otherFirm);
    $otherCertificate = phase4Batch6AuthCertificate($otherEnrollment, $otherQuarter, $otherIssuer);

    $this->actingAs($student)
        ->get('/student/certificate?course_id='.$otherCourse->id.'&firm_id='.$otherFirm->id.'&enrollment_id='.$otherEnrollment->id.'&certificate_id='.$otherCertificate->id)
        ->assertOk()
        ->assertSee($ownCertificate->certificate_number)
        ->assertDontSee($otherCertificate->certificate_number)
        ->assertDontSee($otherFirm->name);
});

it('redirects unauthenticated users from student certificate status', function () {
    $this->get(route('student.certificate.status'))
        ->assertRedirect(route('login'));
});

it('registers only approved certification routes', function () {
    expect(Route::has('faculty.courses.certification-readiness'))->toBeTrue()
        ->and(Route::has('faculty.courses.certificates'))->toBeTrue()
        ->and(Route::has('student.certificate.status'))->toBeTrue()
        ->and(Route::has('faculty.courses.certificates.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.download'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.email'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.template'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.reissue'))->toBeFalse()
        ->and(Route::has('student.certificates.index'))->toBeFalse()
        ->and(Route::has('student.certificate.download'))->toBeTrue()
        ->and(Route::has('student.certificates.download'))->toBeFalse()
        ->and(Route::has('public.certificates.verify'))->toBeTrue();
});
