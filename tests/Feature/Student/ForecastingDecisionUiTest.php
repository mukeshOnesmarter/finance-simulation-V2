<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Decisions\DecisionWorkspace;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function forecastingDecisionUiUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function forecastingDecisionUiScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function forecastingDecisionUiCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => forecastingDecisionUiScenario()->id,
        'name' => 'Forecasting Decisions Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function forecastingDecisionUiQuarter(Course $course): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => CourseQuarterState::OPEN,
    ]);
}

function forecastingDecisionUiAssignStudent(User $student, Course $course): Firm
{
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Forecasting Firm']);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);

    return $firm;
}

function forecastingDecisionUiCategory(Course $course, string $code): ScenarioDecisionCategory
{
    return ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->where('code', $code)
        ->firstOrFail();
}

function forecastingDecisionUiEnable(Course $course, string $code, bool $enabled = true): CourseQuarterDecisionEnabled
{
    return CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => forecastingDecisionUiCategory($course, $code)->id,
        'enabled' => $enabled,
        'read_only' => false,
    ]);
}

function forecastingDecisionUiTableCount(string $table): int
{
    return Schema::hasTable($table) ? DB::table($table)->count() : 0;
}

it('renders forecasting tab and fields from scenario input fields when enabled', function () {
    $student = forecastingDecisionUiUser(RoleName::STUDENT);
    $course = forecastingDecisionUiCourse();
    $quarter = forecastingDecisionUiQuarter($course);
    forecastingDecisionUiAssignStudent($student, $course);
    forecastingDecisionUiEnable($course, 'forecasting');

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Forecasting')
        ->assertSee('P1 Demand Forecast — R1 (Northeast)')
        ->assertSee('P1 Demand Forecast — R2 (Central)')
        ->assertSee('P1 Demand Forecast — R3 (West)')
        ->assertSee('P2 Demand Forecast — R1 (Northeast)')
        ->assertSee('P2 Demand Forecast — R2 (Central)')
        ->assertSee('P2 Demand Forecast — R3 (West)')
        ->assertSee('Forecast Confidence')
        ->assertSee('Estimated P1 unit demand for the Northeast region.')
        ->assertSee('Estimated P2 (premium product) unit demand for the West region.')
        ->assertSee("Confidence level for this quarter's demand forecast.")
        ->assertSee('Save changes')
        ->assertSee('Submit final');
});

it('renders numeric forecasting inputs and default values', function () {
    $student = forecastingDecisionUiUser(RoleName::STUDENT);
    $course = forecastingDecisionUiCourse();
    $quarter = forecastingDecisionUiQuarter($course);
    forecastingDecisionUiAssignStudent($student, $course);
    forecastingDecisionUiEnable($course, 'forecasting');

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSet('decisionValues.forecasting.forecast_p1_r1', 0)
        ->assertSet('decisionValues.forecasting.forecast_p1_r2', 0)
        ->assertSet('decisionValues.forecasting.forecast_p1_r3', 0)
        ->assertSet('decisionValues.forecasting.forecast_p2_r1', 0)
        ->assertSet('decisionValues.forecasting.forecast_p2_r2', 0)
        ->assertSet('decisionValues.forecasting.forecast_p2_r3', 0);

    $html = $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('name="forecast_p1_r1"')
        ->and($html)->toContain('name="forecast_p1_r2"')
        ->and($html)->toContain('name="forecast_p1_r3"')
        ->and($html)->toContain('name="forecast_p2_r1"')
        ->and($html)->toContain('name="forecast_p2_r2"')
        ->and($html)->toContain('name="forecast_p2_r3"')
        ->and($html)->toContain('type="number"')
        ->and($html)->toContain('min="0"');
});

it('renders forecast confidence as a dropdown with the allowed values and default', function () {
    $student = forecastingDecisionUiUser(RoleName::STUDENT);
    $course = forecastingDecisionUiCourse();
    $quarter = forecastingDecisionUiQuarter($course);
    forecastingDecisionUiAssignStudent($student, $course);
    forecastingDecisionUiEnable($course, 'forecasting');

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSet('decisionValues.forecasting.forecast_confidence', 'medium');

    $html = $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('name="forecast_confidence"')
        ->and($html)->toContain('value="low"')
        ->and($html)->toContain('value="medium"')
        ->and($html)->toContain('value="high"');
});

it('does not render the forecasting tab when forecasting is disabled', function () {
    $student = forecastingDecisionUiUser(RoleName::STUDENT);
    $course = forecastingDecisionUiCourse(['name' => 'Disabled Decisions Course']);
    $quarter = forecastingDecisionUiQuarter($course);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Disabled Firm']);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
    forecastingDecisionUiEnable($course, 'forecasting', false);

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertDontSee('Forecasting')
        ->assertSee('No decision categories are enabled for this quarter yet.');
});

it('does not create decision engine result or statement records when rendering forecasting fields', function () {
    $student = forecastingDecisionUiUser(RoleName::STUDENT);
    $course = forecastingDecisionUiCourse();
    $quarter = forecastingDecisionUiQuarter($course);
    forecastingDecisionUiAssignStudent($student, $course);
    forecastingDecisionUiEnable($course, 'forecasting');

    expect(FirmQuarterDecision::query()->count())->toBe(0);

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('P1 Demand Forecast — R1 (Northeast)');

    expect(FirmQuarterDecision::query()->count())->toBe(0)
        ->and(forecastingDecisionUiTableCount('engine_results'))->toBe(0)
        ->and(forecastingDecisionUiTableCount('statements'))->toBe(0);
});




