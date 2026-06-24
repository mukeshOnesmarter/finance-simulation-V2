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
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase4AuthorizationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase4AuthorizationScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase4AuthorizationCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => phase4AuthorizationScenario()->id,
        'name' => 'Phase 4 Authorization Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function phase4AuthorizationQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::OPEN, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
    ]);
}

function phase4AuthorizationAssignStudent(User $student, Course $course, ?Firm $firm = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Firm
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Authorization Firm']);

    Enrollment::factory()->forCourse($course)->create([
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

    return $firm;
}

function phase4AuthorizationEnable(Course $course, string $code, bool $enabled = true, bool $readOnly = false, int $quarterNumber = 1): CourseQuarterDecisionEnabled
{
    $category = ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->where('code', $code)
        ->firstOrFail();

    return CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => $quarterNumber,
        'scenario_decision_category_id' => $category->id,
        'enabled' => $enabled,
        'read_only' => $readOnly,
    ]);
}

function phase4AuthorizationReadyWorkspace(string $category = 'forecasting', bool $enabled = true, bool $readOnly = false): array
{
    $student = phase4AuthorizationUser(RoleName::STUDENT);
    $course = phase4AuthorizationCourse();
    $quarter = phase4AuthorizationQuarter($course);
    $firm = phase4AuthorizationAssignStudent($student, $course);
    phase4AuthorizationEnable($course, $category, $enabled, $readOnly);

    return compact('student', 'course', 'quarter', 'firm');
}

function phase4AuthorizationSetValues(\Livewire\Features\SupportTesting\Testable $component, array $values): \Livewire\Features\SupportTesting\Testable
{
    foreach ($values as $path => $value) {
        $component->set($path, $value);
    }

    return $component;
}

function phase4AuthorizationForecastingValues(int|string $p1 = 120, int|string $p2 = 240, string $confidence = 'high'): array
{
    return [
        'decisionValues.forecasting.forecast_p1_r1' => $p1,
        'decisionValues.forecasting.forecast_p1_r2' => $p1,
        'decisionValues.forecasting.forecast_p1_r3' => $p1,
        'decisionValues.forecasting.forecast_p2_r1' => $p2,
        'decisionValues.forecasting.forecast_p2_r2' => $p2,
        'decisionValues.forecasting.forecast_p2_r3' => $p2,
        'decisionValues.forecasting.forecast_confidence' => $confidence,
    ];
}

function phase4AuthorizationPricingValues(int|string $p1 = 525, int|string $p2 = 875, string $discount = 'moderate'): array
{
    return [
        'decisionValues.pricing.price_p1_r1' => $p1,
        'decisionValues.pricing.price_p1_r2' => $p1,
        'decisionValues.pricing.price_p1_r3' => $p1,
        'decisionValues.pricing.price_p2_r1' => $p2,
        'decisionValues.pricing.price_p2_r2' => $p2,
        'decisionValues.pricing.price_p2_r3' => $p2,
        'decisionValues.pricing.discount_policy' => $discount,
    ];
}

it('enforces student decision route authorization boundaries', function () {
    $student = phase4AuthorizationUser(RoleName::STUDENT);
    $course = phase4AuthorizationCourse(['name' => 'Target Authorization Course']);
    $quarter = phase4AuthorizationQuarter($course);
    $firm = phase4AuthorizationAssignStudent($student, $course);

    $otherCourse = phase4AuthorizationCourse(['name' => 'Other Authorization Course']);
    $otherQuarter = phase4AuthorizationQuarter($otherCourse);
    $otherFirm = Firm::factory()->for($otherCourse)->create(['firm_number' => 1, 'name' => 'Other Firm']);
    $otherStudent = phase4AuthorizationUser(RoleName::STUDENT);
    phase4AuthorizationAssignStudent($otherStudent, $otherCourse, $otherFirm);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$otherCourse, $otherQuarter]))
        ->assertForbidden();

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]).'?firm_id='.$otherFirm->id)
        ->assertOk()
        ->assertSee($firm->name)
        ->assertDontSee($otherFirm->name);
});

it('blocks decision workspace access when course or quarter state is not ready', function () {
    $student = phase4AuthorizationUser(RoleName::STUDENT);
    $inactiveCourse = phase4AuthorizationCourse(['state' => CourseState::DEPLOYED_TO_STUDENTS]);
    $inactiveQuarter = phase4AuthorizationQuarter($inactiveCourse);
    phase4AuthorizationAssignStudent($student, $inactiveCourse);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$inactiveCourse, $inactiveQuarter]))
        ->assertForbidden();

    $activeCourse = phase4AuthorizationCourse();
    $lockedQuarter = phase4AuthorizationQuarter($activeCourse, CourseQuarterState::LOCKED);
    phase4AuthorizationAssignStudent($student, $activeCourse);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$activeCourse, $lockedQuarter]))
        ->assertForbidden();
});

it('blocks draft save and submit when the quarter is no longer open', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = phase4AuthorizationReadyWorkspace('forecasting');

    $component = phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationForecastingValues(),
    );

    CourseQuarter::query()->whereKey($quarter->id)->update(['state' => CourseQuarterState::CLOSED->value]);

    $component->call('saveDraft', 'forecasting')->assertHasErrors(['decisionValues.forecasting']);
    $component->call('submitDecision', 'forecasting')->assertHasErrors(['decisionValues.forecasting']);

    expect(FirmQuarterDecision::query()->count())->toBe(0);
});

it('blocks disabled and read only categories from save and submit', function (bool $enabled, bool $readOnly) {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = phase4AuthorizationReadyWorkspace('forecasting', $enabled, $readOnly);

    $component = phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationForecastingValues(),
    );

    $component->call('saveDraft', 'forecasting')->assertHasErrors(['decisionValues.forecasting']);
    $component->call('submitDecision', 'forecasting')->assertHasErrors(['decisionValues.forecasting']);

    expect(FirmQuarterDecision::query()->count())->toBe(0);
})->with([
    'disabled' => [false, false],
    'read only' => [true, true],
]);

it('denies faculty and admin only users while allowing multi role students with valid enrollment', function () {
    $faculty = phase4AuthorizationUser(RoleName::FACULTY);
    $admin = phase4AuthorizationUser(RoleName::ADMIN);
    $multiRoleStudent = phase4AuthorizationUser(RoleName::ADMIN, RoleName::STUDENT);
    $course = phase4AuthorizationCourse(['name' => 'Multi Role Decision Course']);
    $quarter = phase4AuthorizationQuarter($course);
    phase4AuthorizationAssignStudent($multiRoleStudent, $course);
    phase4AuthorizationEnable($course, 'forecasting');

    Livewire::actingAs($faculty)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertForbidden();

    Livewire::actingAs($admin)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertForbidden();

    phase4AuthorizationSetValues(
        Livewire::actingAs($multiRoleStudent)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationForecastingValues(),
    )->call('saveDraft', 'forecasting')->assertHasNoErrors();
});

it('validates forecasting decision payloads', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = phase4AuthorizationReadyWorkspace('forecasting');

    phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationForecastingValues('bad', 240, 'high'),
    )->call('saveDraft', 'forecasting')->assertHasErrors(['decisionValues.forecasting.forecast_p1_r1']);

    phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationForecastingValues(120, -1, 'high'),
    )->call('saveDraft', 'forecasting')->assertHasErrors(['decisionValues.forecasting.forecast_p2_r1']);

    phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationForecastingValues(120, 240, 'certain'),
    )->call('saveDraft', 'forecasting')->assertHasErrors(['decisionValues.forecasting.forecast_confidence']);

    phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationForecastingValues(120, 240, ''),
    )->call('saveDraft', 'forecasting')->assertHasErrors(['decisionValues.forecasting.forecast_confidence']);

    phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationForecastingValues(),
    )->set('decisionValues.forecasting.unexpected_field', 'nope')
        ->call('saveDraft', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting.unexpected_field']);

    phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationForecastingValues(),
    )->call('saveDraft', 'forecasting')->assertHasNoErrors();
});

it('validates pricing decision payloads', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = phase4AuthorizationReadyWorkspace('pricing');

    phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationPricingValues('bad', 875, 'moderate'),
    )->call('submitDecision', 'pricing')->assertHasErrors(['decisionValues.pricing.price_p1_r1']);

    phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationPricingValues(525, -1, 'moderate'),
    )->call('submitDecision', 'pricing')->assertHasErrors(['decisionValues.pricing.price_p2_r1']);

    phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationPricingValues(525, 875, 'extreme'),
    )->call('submitDecision', 'pricing')->assertHasErrors(['decisionValues.pricing.discount_policy']);

    phase4AuthorizationSetValues(
        Livewire::actingAs($student)->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]),
        phase4AuthorizationPricingValues(),
    )->call('submitDecision', 'pricing')->assertHasNoErrors();
});
