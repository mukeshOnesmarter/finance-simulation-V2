<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Livewire\Student\Decisions\DecisionWorkspace;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function closeQuarterUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function closeQuarterScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function closeQuarterCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => closeQuarterScenario()->id,
        'name' => 'Engine Run Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function closeQuarterAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function closeQuarterQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::OPEN, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => $state === CourseQuarterState::OPEN ? now() : null,
    ]);
}

function closeQuarterFirm(Course $course, int $firmNumber = 1): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => "Firm {$firmNumber}",
    ]);
}

function closeQuarterDecision(CourseQuarter $quarter, Firm $firm, string $category = 'forecasting'): FirmQuarterDecision
{
    return FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => $category,
            'decisions' => [
                'forecast_p1_r1' => 120,
                'forecast_p1_r2' => 120,
                'forecast_p1_r3' => 120,
                'forecast_p2_r1' => 240,
                'forecast_p2_r2' => 240,
                'forecast_p2_r3' => 240,
                'forecast_confidence' => 'high',
            ],
        ]);
}

function closeQuarterStudentEnrollment(User $student, Course $course, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
}

function closeQuarterCategory(Course $course, string $code): ScenarioDecisionCategory
{
    return ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->where('code', $code)
        ->firstOrFail();
}

function closeQuarterEnable(Course $course, string $code = 'forecasting'): CourseQuarterDecisionEnabled
{
    return CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => closeQuarterCategory($course, $code)->id,
        'enabled' => true,
        'read_only' => false,
    ]);
}

function closeQuarterComponent(User $faculty, Course $course): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course]);
}

it('allows assigned faculty and co-faculty to close an open quarter and run the engine', function (string $facultyRole) {
    $faculty = closeQuarterUser(RoleName::FACULTY);
    $course = closeQuarterCourse();
    $quarter = closeQuarterQuarter($course);
    $firmA = closeQuarterFirm($course, 1);
    $firmB = closeQuarterFirm($course, 2);
    $decision = closeQuarterDecision($quarter, $firmA);
    closeQuarterAssignFaculty($course, $faculty, $facultyRole);

    closeQuarterComponent($faculty, $course)
        ->assertSee('Close Quarter')
        ->assertSee('Closing the quarter locks student decisions and generates engine results')
        ->call('closeCurrentQuarter')
        ->assertHasNoErrors()
        ->assertDispatched('quarter-closed')
        ->assertSee('CLOSED')
        ->assertSee('2')
        ->assertDontSee('Close Quarter');

    $quarter->refresh();
    $decision->refresh();
    $results = EngineResult::query()->where('course_quarter_id', $quarter->id)->get();
    $storedResult = $results->firstWhere('firm_id', $firmB->id);

    expect($quarter->state)->toBe(CourseQuarterState::CLOSED)
        ->and($quarter->closed_at)->not->toBeNull()
        ->and($quarter->closed_by_faculty_id)->toBe($faculty->id)
        ->and($decision->locked_at)->not->toBeNull()
        ->and($results)->toHaveCount(2)
        ->and($storedResult)->not->toBeNull()
        ->and($storedResult->results)->toHaveCount(125)
        ->and(array_keys($storedResult->results))->toBe(ManufacturingCFEngine::FIELD_KEYS)
        ->and($storedResult->generated_by_user_id)->toBe($faculty->id);

    $activity = Activity::query()
        ->where('log_name', 'engine_run')
        ->where('subject_type', CourseQuarter::class)
        ->where('subject_id', (string) $quarter->id)
        ->firstOrFail();

    expect($activity->causer_id)->toBe($faculty->id)
        ->and($activity->properties->get('course_id'))->toBe($course->id)
        ->and($activity->properties->get('course_quarter_id'))->toBe($quarter->id)
        ->and($activity->properties->get('quarter_number'))->toBe(1)
        ->and($activity->properties->get('firm_count'))->toBe(2)
        ->and($activity->properties->get('engine_result_count'))->toBe(2)
        ->and($activity->properties->get('source'))->toBe('quarter_close');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = closeQuarterUser($role);
    $course = closeQuarterCourse();
    closeQuarterQuarter($course);

    Livewire::actingAs($user)
        ->test(QuarterManagement::class, ['course' => $course])
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('blocks close when the course is not active', function () {
    $faculty = closeQuarterUser(RoleName::FACULTY);
    $course = closeQuarterCourse(['state' => CourseState::DEPLOYED_TO_STUDENTS]);
    $quarter = closeQuarterQuarter($course);
    closeQuarterAssignFaculty($course, $faculty);
    closeQuarterFirm($course);

    closeQuarterComponent($faculty, $course)
        ->assertDontSee('Close Quarter')
        ->call('closeCurrentQuarter')
        ->assertHasErrors(['quarter'])
        ->assertSee('Only active courses can close quarters.');

    expect($quarter->refresh()->state)->toBe(CourseQuarterState::OPEN)
        ->and(EngineResult::query()->count())->toBe(0);
});

it('blocks close when no open quarter exists', function () {
    $faculty = closeQuarterUser(RoleName::FACULTY);
    $course = closeQuarterCourse();
    closeQuarterQuarter($course, CourseQuarterState::LOCKED);
    closeQuarterAssignFaculty($course, $faculty);

    closeQuarterComponent($faculty, $course)
        ->assertDontSee('Close Quarter')
        ->call('closeCurrentQuarter')
        ->assertHasErrors(['quarter'])
        ->assertSee('There is no open quarter to close.');

    expect(EngineResult::query()->count())->toBe(0);
});

it('rolls back decision locks and engine results if the engine throws', function () {
    $faculty = closeQuarterUser(RoleName::FACULTY);
    $course = closeQuarterCourse();
    $quarter = closeQuarterQuarter($course);
    $firm = closeQuarterFirm($course);
    $decision = closeQuarterDecision($quarter, $firm);
    closeQuarterAssignFaculty($course, $faculty);

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine failure');
        }
    });

    expect(fn () => closeQuarterComponent($faculty, $course)->call('closeCurrentQuarter'))
        ->toThrow(RuntimeException::class, 'engine failure');

    expect($quarter->refresh()->state)->toBe(CourseQuarterState::OPEN)
        ->and($quarter->closed_at)->toBeNull()
        ->and($decision->refresh()->locked_at)->toBeNull()
        ->and(EngineResult::query()->count())->toBe(0)
        ->and(Activity::query()->where('log_name', 'engine_run')->count())->toBe(0);
});

it('does not duplicate engine results or show close after the quarter is closed', function () {
    $faculty = closeQuarterUser(RoleName::FACULTY);
    $course = closeQuarterCourse();
    $quarter = closeQuarterQuarter($course);
    closeQuarterAssignFaculty($course, $faculty);
    closeQuarterFirm($course);

    $component = closeQuarterComponent($faculty, $course);

    $component->call('closeCurrentQuarter')->assertHasNoErrors();
    $component->call('closeCurrentQuarter')->assertHasErrors(['quarter']);

    expect($quarter->refresh()->state)->toBe(CourseQuarterState::CLOSED)
        ->and(EngineResult::query()->where('course_quarter_id', $quarter->id)->count())->toBe(1);

    closeQuarterComponent($faculty, $course)
        ->assertDontSee('Close Quarter')
        ->assertSee('CLOSED')
        ->assertSee('1');
});

it('blocks student decision save and submit after close because the quarter is closed', function () {
    $faculty = closeQuarterUser(RoleName::FACULTY);
    $student = closeQuarterUser(RoleName::STUDENT);
    $course = closeQuarterCourse();
    $quarter = closeQuarterQuarter($course);
    $firm = closeQuarterFirm($course);
    closeQuarterAssignFaculty($course, $faculty);
    closeQuarterStudentEnrollment($student, $course, $firm);
    closeQuarterEnable($course);

    $workspace = Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->set('decisionValues.forecasting.forecast_p1_r1', 120)
        ->set('decisionValues.forecasting.forecast_p1_r2', 120)
        ->set('decisionValues.forecasting.forecast_p1_r3', 120)
        ->set('decisionValues.forecasting.forecast_p2_r1', 240)
        ->set('decisionValues.forecasting.forecast_p2_r2', 240)
        ->set('decisionValues.forecasting.forecast_p2_r3', 240)
        ->set('decisionValues.forecasting.forecast_confidence', 'high');

    closeQuarterComponent($faculty, $course)
        ->call('closeCurrentQuarter')
        ->assertHasNoErrors();

    $workspace->call('saveDraft', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting']);

    $workspace->call('submitDecision', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting']);
});

it('does not add financial statement dashboard or certification routes or views beyond current statements', function () {
    $routeNames = collect(Route::getRoutes())
        ->map(fn ($route) => $route->getName())
        ->filter()
        ->values();

    expect($routeNames->filter(fn (string $name): bool => str_contains($name, 'statements')))->toBeEmpty()
        ->and($routeNames->filter(fn (string $name): bool => str_contains($name, 'results') && ! in_array($name, [
            'faculty.courses.quarters.results',
            'faculty.courses.quarters.firms.financial-results',
            'student.results.index',
            'student.results.income-statement',
            'student.results.balance-sheet',
            'student.results.cash-flow',
            'student.results.notes',
            'student.cfx.final-results',
        ], true)))->toBeEmpty()
        ->and(Route::has('faculty.courses.quarters.firms.income-statement'))->toBeTrue()
        ->and(Route::has('student.results.income-statement'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.balance-sheet'))->toBeTrue()
        ->and(Route::has('student.results.balance-sheet'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.cash-flow'))->toBeTrue()
        ->and(Route::has('student.results.cash-flow'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.notes'))->toBeTrue()
        ->and(Route::has('student.results.notes'))->toBeTrue()
        ->and($routeNames->filter(fn (string $name): bool => str_contains($name, 'certifications')))->toBeEmpty()
        ->and(File::exists(resource_path('views/livewire/faculty/results')))->toBeFalse()
        ->and(File::exists(resource_path('views/livewire/student/statements')))->toBeFalse()
        ->and(File::exists(resource_path('views/livewire/student/certifications')))->toBeFalse();
});
