<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificationReadiness;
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

function certificateActionUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificateActionScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificateActionCourse(string $name = 'Certificate Action Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => certificateActionScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function certificateActionAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function certificateActionQuarter(Course $course, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(2),
        'closed_at' => now()->subDay(),
    ]);
}

function certificateActionFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function certificateActionAssignStudent(User $student, Course $course, ?Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => $state,
        'assigned_to_firm_id' => $firm?->id,
        'assigned_at' => $firm === null ? null : now(),
        'registered_at' => now(),
    ]);

    if ($firm !== null) {
        FirmTeamMember::factory()->for($firm)->for($student)->create([
            'active' => true,
            'removed_at' => null,
        ]);
    }

    return $enrollment;
}

function certificateActionResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0),
            'generated_at' => now()->subDay(),
        ]);
}

function certificateActionReadyFixture(string $role = 'primary'): array
{
    $faculty = certificateActionUser(RoleName::FACULTY);
    $course = certificateActionCourse();
    $quarter = certificateActionQuarter($course, 2);
    $firm = certificateActionFirm($course, 1, 'Ready Certificate Firm');
    $student = certificateActionUser(RoleName::STUDENT);
    $enrollment = certificateActionAssignStudent($student, $course, $firm);
    certificateActionAssignFaculty($course, $faculty, $role);
    $engineResult = certificateActionResult($quarter, $firm);

    return compact('faculty', 'course', 'quarter', 'firm', 'student', 'enrollment', 'engineResult');
}

it('allows assigned faculty and co-faculty to issue certificates from readiness page', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'enrollment' => $enrollment] = certificateActionReadyFixture($role);

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('Issued 1 certificate record(s).');

    expect(Certificate::query()->where('enrollment_id', $enrollment->id)->count())->toBe(1);
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = certificateActionUser($role);
    ['course' => $course] = certificateActionReadyFixture();

    $this->actingAs($user)
        ->get(route('faculty.courses.certification-readiness', $course))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('creates no certificates when no students are ready', function () {
    $faculty = certificateActionUser(RoleName::FACULTY);
    $course = certificateActionCourse('No Ready Certificate Course');
    $firm = certificateActionFirm($course, 1, 'Blocked Firm');
    certificateActionQuarter($course);
    certificateActionAssignFaculty($course, $faculty);
    certificateActionAssignStudent(certificateActionUser(RoleName::STUDENT), $course, $firm);

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('No ready students are available for certificate issuance.');

    expect(Certificate::query()->count())->toBe(0);
});

it('issues certificates only for ready students in a mixed course', function () {
    $faculty = certificateActionUser(RoleName::FACULTY);
    $course = certificateActionCourse('Mixed Certificate Course');
    $quarter = certificateActionQuarter($course);
    $readyFirm = certificateActionFirm($course, 1, 'Ready Firm');
    $blockedFirm = certificateActionFirm($course, 2, 'Blocked Firm');
    $readyEnrollment = certificateActionAssignStudent(certificateActionUser(RoleName::STUDENT), $course, $readyFirm);
    $blockedEnrollment = certificateActionAssignStudent(certificateActionUser(RoleName::STUDENT), $course, $blockedFirm);
    certificateActionAssignFaculty($course, $faculty);
    certificateActionResult($quarter, $readyFirm);

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('Issued 1 certificate record(s).');

    expect(Certificate::query()->where('enrollment_id', $readyEnrollment->id)->exists())->toBeTrue()
        ->and(Certificate::query()->where('enrollment_id', $blockedEnrollment->id)->exists())->toBeFalse();
});

it('does not duplicate certificates on repeated clicks and shows already issued messaging', function () {
    ['faculty' => $faculty, 'course' => $course] = certificateActionReadyFixture();

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('Issued 1 certificate record(s).')
        ->call('issueCertificates')
        ->assertSee('All ready students already have certificate records.');

    expect(Certificate::query()->count())->toBe(1);
});

it('shows certificate counts on readiness page', function () {
    ['faculty' => $faculty, 'course' => $course, 'enrollment' => $enrollment] = certificateActionReadyFixture();
    Certificate::factory()->forEnrollment($enrollment)->forCourse($course)->create();

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertSee('Certificate records: 1 total, 1 for ready students.');
});

it('does not modify engine results or run ManufacturingCFEngine while issuing', function () {
    ['faculty' => $faculty, 'course' => $course, 'engineResult' => $engineResult] = certificateActionReadyFixture();
    $originalEngineResult = $engineResult->fresh()->getAttributes();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('certificate issuance must not run the engine');
        }
    });

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('Issued 1 certificate record(s).');

    expect($engineResult->fresh()->getAttributes())->toBe($originalEngineResult);
});

it('does not create pdf email download artifacts or routes', function () {
    ['faculty' => $faculty, 'course' => $course] = certificateActionReadyFixture();

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('Issued 1 certificate record(s).');

    expect(Route::has('student.results.certificates'))->toBeFalse()
        ->and(Route::has('student.results.certificate-download'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.email'))->toBeFalse();
});
