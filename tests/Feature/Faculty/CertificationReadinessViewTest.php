<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificationReadiness;
use App\Livewire\Faculty\Courses\CourseShow;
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

function certificationReadinessFeatureUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificationReadinessFeatureScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificationReadinessFeatureCourse(string $name = 'Readiness Feature Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => certificationReadinessFeatureScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function certificationReadinessFeatureAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function certificationReadinessFeatureQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function certificationReadinessFeatureFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function certificationReadinessFeatureAssignStudent(User $student, Course $course, ?Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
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

function certificationReadinessFeatureResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0),
            'generated_at' => now()->subDay(),
        ]);
}

function certificationReadinessFeatureReadyFixture(string $role = 'primary'): array
{
    $faculty = certificationReadinessFeatureUser(RoleName::FACULTY);
    $course = certificationReadinessFeatureCourse();
    $quarter = certificationReadinessFeatureQuarter($course, CourseQuarterState::CLOSED, 2);
    $firmA = certificationReadinessFeatureFirm($course, 1, 'Ready Firm A');
    $firmB = certificationReadinessFeatureFirm($course, 2, 'Ready Firm B');

    certificationReadinessFeatureAssignFaculty($course, $faculty, $role);
    certificationReadinessFeatureAssignStudent(certificationReadinessFeatureUser(RoleName::STUDENT), $course, $firmA);
    certificationReadinessFeatureAssignStudent(certificationReadinessFeatureUser(RoleName::STUDENT), $course, $firmB, EnrollmentState::ACTIVE);
    certificationReadinessFeatureResult($quarter, $firmA);
    certificationReadinessFeatureResult($quarter, $firmB);

    return compact('faculty', 'course', 'quarter', 'firmA', 'firmB');
}

it('allows assigned faculty and co-faculty to view certification readiness', function (string $role) {
    ['faculty' => $faculty, 'course' => $course] = certificationReadinessFeatureReadyFixture($role);

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertOk()
        ->assertSee('This creates certificate records only. PDF generation and email delivery will be added later.')
        ->assertSee('Readiness Feature Course');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = certificationReadinessFeatureUser($role);
    ['course' => $course] = certificationReadinessFeatureReadyFixture();

    $this->actingAs($user)
        ->get(route('faculty.courses.certification-readiness', $course))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('shows summary counts firm table and student table', function () {
    ['faculty' => $faculty, 'course' => $course] = certificationReadinessFeatureReadyFixture();

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertSee('Q2')
        ->assertSee('Ready')
        ->assertSee('Firms ready')
        ->assertSee('2 / 2')
        ->assertSee('Students ready')
        ->assertSee('Firm readiness')
        ->assertSee('Ready Firm A')
        ->assertSee('Student readiness')
        ->assertSee('This creates certificate records only. PDF generation and email delivery will be added later.');
});

it('renders no closed quarter safe state', function () {
    $faculty = certificationReadinessFeatureUser(RoleName::FACULTY);
    $course = certificationReadinessFeatureCourse('No Closed Readiness Course');
    $firm = certificationReadinessFeatureFirm($course, 1, 'No Closed Firm');
    certificationReadinessFeatureAssignFaculty($course, $faculty);
    certificationReadinessFeatureAssignStudent(certificationReadinessFeatureUser(RoleName::STUDENT), $course, $firm);

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertSee('Not available')
        ->assertSee('Not ready')
        ->assertSee('No closed quarter exists yet.');
});

it('renders all-ready state', function () {
    ['faculty' => $faculty, 'course' => $course] = certificationReadinessFeatureReadyFixture();

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertSee('Ready')
        ->assertSee('All firms and enrolled students are ready for the future certification workflow.')
        ->assertDontSee('Engine result is missing for the latest closed quarter.');
});

it('renders blocker messages', function () {
    $faculty = certificationReadinessFeatureUser(RoleName::FACULTY);
    $course = certificationReadinessFeatureCourse('Blocked Readiness Course');
    certificationReadinessFeatureQuarter($course);
    $firm = certificationReadinessFeatureFirm($course, 1, 'Blocked Firm');
    certificationReadinessFeatureFirm($course, 2, 'Empty Firm');
    certificationReadinessFeatureAssignFaculty($course, $faculty);
    certificationReadinessFeatureAssignStudent(certificationReadinessFeatureUser(RoleName::STUDENT), $course, null, EnrollmentState::ENROLLED);
    certificationReadinessFeatureAssignStudent(certificationReadinessFeatureUser(RoleName::STUDENT), $course, $firm);

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertSee('Engine result is missing for the latest closed quarter.')
        ->assertSee('Firm has no active members.')
        ->assertSee('Student is not assigned to a firm.')
        ->assertSee('Enrollment is not assigned or active.');
});

it('does not create certificates mutate engine results or run the engine', function () {
    ['faculty' => $faculty, 'course' => $course] = certificationReadinessFeatureReadyFixture();
    $originalResults = EngineResult::query()
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (EngineResult $result): array => [$result->id => [
            'results' => $result->results,
            'generated_at' => $result->generated_at?->toDateTimeString(),
            'updated_at' => $result->updated_at?->toDateTimeString(),
        ]])
        ->all();
    $originalEnrollmentCount = Enrollment::query()->count();
    $originalFirmCount = Firm::query()->count();
    $originalCertificateCount = Certificate::query()->count();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('certification readiness must not run the engine');
        }
    });

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertSee('This creates certificate records only. PDF generation and email delivery will be added later.');

    $currentResults = EngineResult::query()
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (EngineResult $result): array => [$result->id => [
            'results' => $result->results,
            'generated_at' => $result->generated_at?->toDateTimeString(),
            'updated_at' => $result->updated_at?->toDateTimeString(),
        ]])
        ->all();

    expect($currentResults)->toBe($originalResults)
        ->and(Enrollment::query()->count())->toBe($originalEnrollmentCount)
        ->and(Firm::query()->count())->toBe($originalFirmCount)
        ->and(Certificate::query()->count())->toBe($originalCertificateCount)
        ->and(Route::has('student.results.certificates'))->toBeFalse()
        ->and(Route::has('student.results.certificate-download'))->toBeFalse();
});

it('links from the faculty course page', function () {
    ['faculty' => $faculty, 'course' => $course] = certificationReadinessFeatureReadyFixture();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $course))
        ->assertOk()
        ->assertSee('Certification readiness')
        ->assertSee(route('faculty.courses.certification-readiness', $course), false);

    Livewire::actingAs($faculty)
        ->test(CourseShow::class, ['course' => $course])
        ->assertSee('Readiness Feature Course');
});

it('registers only the readiness route for this certification scaffold', function () {
    expect(Route::has('faculty.courses.certification-readiness'))->toBeTrue()
        ->and(Route::has('student.results.certificates'))->toBeFalse()
        ->and(Route::has('student.results.certificate-download'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.issue'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.pdf'))->toBeFalse();
});
