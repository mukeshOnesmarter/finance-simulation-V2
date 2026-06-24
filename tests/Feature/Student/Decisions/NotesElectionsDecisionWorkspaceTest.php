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
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function notesDecisionUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function notesDecisionScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function notesDecisionCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => notesDecisionScenario()->id,
        'name' => 'Notes Election Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function notesDecisionQuarter(Course $course): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => CourseQuarterState::OPEN,
    ]);
}

function notesDecisionCategory(Course $course, string $code = 'notes_elections'): ScenarioDecisionCategory
{
    return ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->where('code', $code)
        ->firstOrFail();
}

function notesDecisionEnable(Course $course, string $code = 'notes_elections', bool $enabled = true): CourseQuarterDecisionEnabled
{
    return CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => notesDecisionCategory($course, $code)->id,
        'enabled' => $enabled,
        'read_only' => false,
    ]);
}

function notesDecisionAssignStudent(User $student, Course $course): Firm
{
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Notes Firm']);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);

    return $firm;
}

function notesDecisionSetup(bool $enabled = true): array
{
    $student = notesDecisionUser(RoleName::STUDENT);
    $course = notesDecisionCourse();
    $quarter = notesDecisionQuarter($course);
    $firm = notesDecisionAssignStudent($student, $course);
    notesDecisionEnable($course, 'notes_elections', $enabled);

    return compact('student', 'course', 'quarter', 'firm');
}

function notesDecisionComponent(User $student, Course $course, CourseQuarter $quarter): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]);
}

function notesDecisionValues(array $overrides = []): array
{
    return array_merge([
        'fob_terms' => 'FOB Destination',
        'inv_method' => 'FIFO',
        'depr_method' => 'Straight-Line',
        'life_mfg' => 10,
        'life_tech' => 5,
        'life_dc' => 20,
        'cap_threshold' => '25000',
        'overhead_rate' => 0.75,
        'carry_cost_treat' => 'Period Cost (Expense)',
        'sl_class' => 'Operating Expense',
        'proc_terms' => 'FOB Destination',
        'rebate_method' => 'Most Likely Estimate',
        'allowance_pct' => 0.02,
        'nrv_assess' => 'Yes',
        'nrv_writedown' => 0,
        'carry_cap' => 0,
        'warranty_rate' => 0.01,
    ], $overrides);
}

function notesDecisionSetValues(\Livewire\Features\SupportTesting\Testable $component, array $values): \Livewire\Features\SupportTesting\Testable
{
    foreach ($values as $key => $value) {
        $component->set("decisionValues.notes_elections.{$key}", $value);
    }

    return $component;
}

it('populates the existing notes elections category without changing category count or regressions', function () {
    $scenario = notesDecisionScenario();
    $categories = ScenarioDecisionCategory::query()
        ->where('scenario_id', $scenario->id)
        ->get();
    $notes = $categories->firstWhere('code', 'notes_elections');
    $forecasting = $categories->firstWhere('code', 'forecasting');
    $pricing = $categories->firstWhere('code', 'pricing');

    expect($categories)->toHaveCount(9)
        ->and($notes)->not->toBeNull()
        ->and($notes->input_fields['fields'])->toHaveCount(17)
        ->and($notes->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($notes->input_fields['source'])->toBe('phase_4_batch_2_task_80c')
        ->and(collect($forecasting->input_fields['fields'])->pluck('key')->all())->toBe([
            'forecast_p1_r1',
            'forecast_p1_r2',
            'forecast_p1_r3',
            'forecast_p2_r1',
            'forecast_p2_r2',
            'forecast_p2_r3',
            'forecast_confidence',
        ])
        ->and(collect($pricing->input_fields['fields'])->pluck('key')->all())->toBe([
            'price_p1_r1',
            'price_p1_r2',
            'price_p1_r3',
            'price_p2_r1',
            'price_p2_r2',
            'price_p2_r3',
            'discount_policy',
        ]);
});

it('renders notes elections through the generic decision workspace when enabled', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = notesDecisionSetup();

    notesDecisionComponent($student, $course, $quarter)
        ->assertSee('Notes Elections')
        ->assertSee('FOB Terms (Revenue Recognition)')
        ->assertSee('Inventory Valuation Method')
        ->assertSee('Warranty Reserve Rate (% of Net Revenue)')
        ->assertSee('Determines when revenue is recognized and which party bears in-transit risk.')
        ->assertSee('Save changes')
        ->assertSee('Submit final');
});

it('does not show the notes elections tab when disabled', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = notesDecisionSetup(false);

    notesDecisionComponent($student, $course, $quarter)
        ->assertDontSee('Notes Elections')
        ->assertSee('No decision categories are enabled for this quarter yet.');
});

it('loads notes elections defaults and partial stored values', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = notesDecisionSetup();

    notesDecisionComponent($student, $course, $quarter)
        ->assertSet('decisionValues.notes_elections.fob_terms', 'FOB Destination')
        ->assertSet('decisionValues.notes_elections.inv_method', 'FIFO')
        ->assertSet('decisionValues.notes_elections.overhead_rate', 0.75)
        ->assertSet('decisionValues.notes_elections.cap_threshold', '25000');

    FirmQuarterDecision::factory()->forCourseQuarter($quarter)->forFirm($firm)->create([
        'category' => 'notes_elections',
        'decisions' => [
            'inv_method' => 'LIFO',
            'warranty_rate' => 0.015,
        ],
    ]);

    notesDecisionComponent($student, $course, $quarter)
        ->assertSet('decisionValues.notes_elections.inv_method', 'LIFO')
        ->assertSet('decisionValues.notes_elections.warranty_rate', 0.015)
        ->assertSet('decisionValues.notes_elections.fob_terms', 'FOB Destination')
        ->assertSet('decisionValues.notes_elections.cap_threshold', '25000');
});

it('renders dropdown allowed values and numeric min max metadata', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = notesDecisionSetup();

    $html = $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('name="fob_terms"')
        ->and($html)->toContain('value="FOB Shipping Point"')
        ->and($html)->toContain('value="FOB Destination"')
        ->and($html)->toContain('name="inv_method"')
        ->and($html)->toContain('value="FIFO"')
        ->and($html)->toContain('value="LIFO"')
        ->and($html)->toContain('value="Weighted Average"')
        ->and($html)->toContain('name="cap_threshold"')
        ->and($html)->toContain('value="25000"')
        ->and($html)->toContain('name="overhead_rate"')
        ->and($html)->toContain('min="0.5"')
        ->and($html)->toContain('max="1"')
        ->and($html)->toContain('name="warranty_rate"')
        ->and($html)->toContain('max="0.05"');
});

it('saves and submits notes elections with activity logs', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = notesDecisionSetup();

    $component = notesDecisionSetValues(
        notesDecisionComponent($student, $course, $quarter),
        notesDecisionValues([
            'inv_method' => 'LIFO',
            'cap_threshold' => '25000',
            'warranty_rate' => 0.015,
        ]),
    );

    $component->call('saveDraft', 'notes_elections')->assertHasNoErrors();

    $draft = FirmQuarterDecision::query()->where('category', 'notes_elections')->firstOrFail();

    expect($draft->course_quarter_id)->toBe($quarter->id)
        ->and($draft->firm_id)->toBe($firm->id)
        ->and($draft->submitted_at)->toBeNull()
        ->and($draft->decisions['inv_method'])->toBe('LIFO')
        ->and($draft->decisions['cap_threshold'])->toBe('25000')
        ->and($draft->decisions['warranty_rate'])->toEqual(0.015);

    $component->call('submitDecision', 'notes_elections')->assertHasNoErrors();

    $submitted = $draft->refresh();

    expect($submitted->submitted_at)->not->toBeNull()
        ->and($submitted->submitted_by_user_id)->toBe($student->id)
        ->and(Activity::query()->where('log_name', 'decision_state')->where('properties->category', 'notes_elections')->where('properties->source', 'draft')->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'decision_state')->where('properties->category', 'notes_elections')->where('properties->source', 'submit')->count())->toBe(1);
});

it('moves notes elections back to draft after submit when saving changes', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = notesDecisionSetup();
    $component = notesDecisionSetValues(notesDecisionComponent($student, $course, $quarter), notesDecisionValues());

    $component->call('submitDecision', 'notes_elections')->assertHasNoErrors();
    $submitted = FirmQuarterDecision::query()->where('category', 'notes_elections')->firstOrFail();

    expect($submitted->submitted_at)->not->toBeNull();

    notesDecisionSetValues($component, notesDecisionValues(['inv_method' => 'LIFO']))
        ->call('saveDraft', 'notes_elections')
        ->assertHasNoErrors();

    $draft = FirmQuarterDecision::query()->where('category', 'notes_elections')->firstOrFail();

    expect($draft->id)->toBe($submitted->id)
        ->and($draft->submitted_at)->toBeNull()
        ->and($draft->submitted_by_user_id)->toBeNull()
        ->and($draft->decisions['inv_method'])->toBe('LIFO')
        ->and(FirmQuarterDecision::query()->where('category', 'notes_elections')->count())->toBe(1);
});

it('validates notes elections dropdown and numeric boundaries', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = notesDecisionSetup();

    notesDecisionSetValues(notesDecisionComponent($student, $course, $quarter), notesDecisionValues(['inv_method' => 'Average']))
        ->call('saveDraft', 'notes_elections')
        ->assertHasErrors(['decisionValues.notes_elections.inv_method']);

    notesDecisionSetValues(notesDecisionComponent($student, $course, $quarter), notesDecisionValues(['overhead_rate' => 0.49]))
        ->call('saveDraft', 'notes_elections')
        ->assertHasErrors(['decisionValues.notes_elections.overhead_rate']);

    notesDecisionSetValues(notesDecisionComponent($student, $course, $quarter), notesDecisionValues(['overhead_rate' => 1.01]))
        ->call('saveDraft', 'notes_elections')
        ->assertHasErrors(['decisionValues.notes_elections.overhead_rate']);

    notesDecisionSetValues(notesDecisionComponent($student, $course, $quarter), notesDecisionValues(['overhead_rate' => 0.50]))
        ->call('saveDraft', 'notes_elections')
        ->assertHasNoErrors();

    notesDecisionSetValues(notesDecisionComponent($student, $course, $quarter), notesDecisionValues(['overhead_rate' => 1.00]))
        ->call('saveDraft', 'notes_elections')
        ->assertHasNoErrors();
});

it('keeps forecasting save and submit working after notes election seeding', function () {
    $student = notesDecisionUser(RoleName::STUDENT);
    $course = notesDecisionCourse();
    $quarter = notesDecisionQuarter($course);
    notesDecisionAssignStudent($student, $course);
    notesDecisionEnable($course, 'forecasting');

    $component = notesDecisionComponent($student, $course, $quarter)
        ->set('decisionValues.forecasting.forecast_p1_r1', 123)
        ->set('decisionValues.forecasting.forecast_p1_r2', 123)
        ->set('decisionValues.forecasting.forecast_p1_r3', 123)
        ->set('decisionValues.forecasting.forecast_p2_r1', 456)
        ->set('decisionValues.forecasting.forecast_p2_r2', 456)
        ->set('decisionValues.forecasting.forecast_p2_r3', 456)
        ->set('decisionValues.forecasting.forecast_confidence', 'high');

    $component->call('saveDraft', 'forecasting')->assertHasNoErrors();
    $component->call('submitDecision', 'forecasting')->assertHasNoErrors();

    $decision = FirmQuarterDecision::query()->where('category', 'forecasting')->firstOrFail();

    expect($decision->decisions['forecast_p1_r1'])->toBe(123)
        ->and($decision->submitted_at)->not->toBeNull();
});
