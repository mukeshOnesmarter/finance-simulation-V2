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
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function decisionDraftSubmitUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function decisionDraftSubmitScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function decisionDraftSubmitCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => decisionDraftSubmitScenario()->id,
        'name' => 'Decision Save Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function decisionDraftSubmitQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::OPEN): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => $state,
    ]);
}

function decisionDraftSubmitCategory(Course $course, string $code): ScenarioDecisionCategory
{
    return ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->where('code', $code)
        ->firstOrFail();
}

function decisionDraftSubmitEnable(Course $course, string $code, bool $enabled = true, bool $readOnly = false): CourseQuarterDecisionEnabled
{
    return CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => decisionDraftSubmitCategory($course, $code)->id,
        'enabled' => $enabled,
        'read_only' => $readOnly,
    ]);
}

function decisionDraftSubmitAssignStudent(User $student, Course $course, ?Firm $firm = null): Firm
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Decision Firm']);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);

    return $firm;
}

function decisionDraftSubmitSetup(string $category = 'forecasting', bool $enabled = true, bool $readOnly = false): array
{
    $student = decisionDraftSubmitUser(RoleName::STUDENT);
    $course = decisionDraftSubmitCourse();
    $quarter = decisionDraftSubmitQuarter($course);
    $firm = decisionDraftSubmitAssignStudent($student, $course);
    decisionDraftSubmitEnable($course, $category, $enabled, $readOnly);

    return compact('student', 'course', 'quarter', 'firm');
}

function decisionDraftSubmitForecastingValues(int $p1 = 120, int $p2 = 240, string $confidence = 'high'): array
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

function decisionDraftSubmitPricingValues(int $p1 = 525, int $p2 = 875, string $discount = 'moderate'): array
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

function decisionDraftSubmitComponent(User $student, Course $course, CourseQuarter $quarter): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter]);
}

function decisionDraftSubmitSetValues(\Livewire\Features\SupportTesting\Testable $component, array $values): \Livewire\Features\SupportTesting\Testable
{
    foreach ($values as $path => $value) {
        $component->set($path, $value);
    }

    return $component;
}

function decisionDraftSubmitTableCount(string $table): int
{
    return Schema::hasTable($table) ? DB::table($table)->count() : 0;
}

it('allows an authorized student to save a forecasting draft', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = decisionDraftSubmitSetup('forecasting');

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    )->call('saveDraft', 'forecasting')->assertHasNoErrors();

    $decision = FirmQuarterDecision::query()->where('category', 'forecasting')->firstOrFail();

    expect($decision->course_quarter_id)->toBe($quarter->id)
        ->and($decision->firm_id)->toBe($firm->id)
        ->and($decision->decisions)->toBe([
            'forecast_p1_r1' => 120,
            'forecast_p1_r2' => 120,
            'forecast_p1_r3' => 120,
            'forecast_p2_r1' => 240,
            'forecast_p2_r2' => 240,
            'forecast_p2_r3' => 240,
            'forecast_confidence' => 'high',
        ])
        ->and($decision->submitted_at)->toBeNull()
        ->and($decision->submitted_by_user_id)->toBeNull();
});

it('allows an authorized student to submit forecasting decisions', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = decisionDraftSubmitSetup('forecasting');

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(140, 280, 'medium'),
    )->call('submitDecision', 'forecasting')->assertHasNoErrors();

    $decision = FirmQuarterDecision::query()->where('category', 'forecasting')->firstOrFail();

    expect($decision->firm_id)->toBe($firm->id)
        ->and($decision->submitted_at)->not->toBeNull()
        ->and($decision->submitted_by_user_id)->toBe($student->id)
        ->and($decision->decisions['forecast_confidence'])->toBe('medium');
});

it('allows an authorized student to save a pricing draft', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('pricing');

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitPricingValues(),
    )->call('saveDraft', 'pricing')->assertHasNoErrors();

    $decision = FirmQuarterDecision::query()->where('category', 'pricing')->firstOrFail();

    expect($decision->decisions)->toBe([
        'price_p1_r1' => 525,
        'price_p1_r2' => 525,
        'price_p1_r3' => 525,
        'price_p2_r1' => 875,
        'price_p2_r2' => 875,
        'price_p2_r3' => 875,
        'discount_policy' => 'moderate',
    ])->and($decision->submitted_at)->toBeNull();
});

it('allows an authorized student to submit pricing decisions', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('pricing');

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitPricingValues(540, 900, 'aggressive'),
    )->call('submitDecision', 'pricing')->assertHasNoErrors();

    $decision = FirmQuarterDecision::query()->where('category', 'pricing')->firstOrFail();

    expect($decision->submitted_at)->not->toBeNull()
        ->and($decision->submitted_by_user_id)->toBe($student->id)
        ->and($decision->decisions['discount_policy'])->toBe('aggressive');
});

it('updates existing decision rows instead of duplicating them', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting');

    $component = decisionDraftSubmitComponent($student, $course, $quarter);

    decisionDraftSubmitSetValues($component, decisionDraftSubmitForecastingValues(100, 200, 'low'))
        ->call('saveDraft', 'forecasting')
        ->assertHasNoErrors();

    decisionDraftSubmitSetValues($component, decisionDraftSubmitForecastingValues(150, 250, 'high'))
        ->call('saveDraft', 'forecasting')
        ->assertHasNoErrors();

    expect(FirmQuarterDecision::query()->where('category', 'forecasting')->count())->toBe(1)
        ->and(FirmQuarterDecision::query()->firstOrFail()->decisions['forecast_p1_r1'])->toBe(150);
});

it('keeps submitted decisions editable and resubmittable while the quarter is open', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('pricing');

    $component = decisionDraftSubmitComponent($student, $course, $quarter);

    decisionDraftSubmitSetValues($component, decisionDraftSubmitPricingValues(500, 850, 'none'))
        ->call('submitDecision', 'pricing')
        ->assertHasNoErrors();

    decisionDraftSubmitSetValues($component, decisionDraftSubmitPricingValues(575, 925, 'moderate'))
        ->call('submitDecision', 'pricing')
        ->assertHasNoErrors();

    $decision = FirmQuarterDecision::query()->where('category', 'pricing')->firstOrFail();

    expect(FirmQuarterDecision::query()->where('category', 'pricing')->count())->toBe(1)
        ->and($decision->submitted_at)->not->toBeNull()
        ->and($decision->decisions['price_p1_r1'])->toBe(575);
});


it('moves a submitted category back to draft when saving a draft after submit', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting');

    $component = decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(140, 280, 'high'),
    );

    $component->call('submitDecision', 'forecasting')->assertHasNoErrors();

    $submittedDecision = FirmQuarterDecision::query()->where('category', 'forecasting')->firstOrFail();

    expect($submittedDecision->submitted_at)->not->toBeNull()
        ->and($submittedDecision->submitted_by_user_id)->toBe($student->id);

    decisionDraftSubmitSetValues($component, decisionDraftSubmitForecastingValues(150, 250, 'medium'))
        ->call('saveDraft', 'forecasting')
        ->assertHasNoErrors()
        ->assertSee('Draft saved')
        ->assertDontSee('Submitted');

    $draftDecision = FirmQuarterDecision::query()->where('category', 'forecasting')->firstOrFail();

    expect($draftDecision->id)->toBe($submittedDecision->id)
        ->and($draftDecision->submitted_at)->toBeNull()
        ->and($draftDecision->submitted_by_user_id)->toBeNull()
        ->and($draftDecision->decisions['forecast_p1_r1'])->toBe(150)
        ->and(FirmQuarterDecision::query()->where('category', 'forecasting')->count())->toBe(1);
});

it('rejects numeric values above a field maximum', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting');
    $category = decisionDraftSubmitCategory($course, 'forecasting');
    $inputFields = $category->input_fields;
    $inputFields['fields'][0]['validation']['max'] = 500;
    $category->forceFill(['input_fields' => $inputFields])->save();

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(501, 240, 'high'),
    )->call('submitDecision', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting.forecast_p1_r1']);

    expect(FirmQuarterDecision::query()->count())->toBe(0);
});
it('loads existing saved values when returning to the page', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = decisionDraftSubmitSetup('forecasting');

    FirmQuarterDecision::factory()->forCourseQuarter($quarter)->forFirm($firm)->create([
        'category' => 'forecasting',
        'decisions' => [
            'forecast_p1_r1' => 321,
            'forecast_p2_r1' => 654,
            'forecast_confidence' => 'low',
        ],
    ]);

    decisionDraftSubmitComponent($student, $course, $quarter)
        ->assertSet('decisionValues.forecasting.forecast_p1_r1', 321)
        ->assertSet('decisionValues.forecasting.forecast_p2_r1', 654)
        ->assertSet('decisionValues.forecasting.forecast_confidence', 'low');
});

it('loads defaults when no saved decision row exists', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('pricing');

    decisionDraftSubmitComponent($student, $course, $quarter)
        ->assertSet('decisionValues.pricing.price_p1_r1', 500)
        ->assertSet('decisionValues.pricing.price_p2_r1', 850)
        ->assertSet('decisionValues.pricing.discount_policy', 'none');
});

it('rejects invalid numeric values', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting');

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    )->set('decisionValues.forecasting.forecast_p1_r1', 'not numeric')
        ->call('saveDraft', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting.forecast_p1_r1']);

    expect(FirmQuarterDecision::query()->count())->toBe(0);
});

it('rejects negative numeric values below the field minimum', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting');

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    )->set('decisionValues.forecasting.forecast_p2_r1', -1)
        ->call('submitDecision', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting.forecast_p2_r1']);

    expect(FirmQuarterDecision::query()->count())->toBe(0);
});

it('rejects invalid dropdown values', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('pricing');

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitPricingValues(),
    )->set('decisionValues.pricing.discount_policy', 'wild')
        ->call('saveDraft', 'pricing')
        ->assertHasErrors(['decisionValues.pricing.discount_policy']);
});

it('rejects unknown decision fields', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting');

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    )->set('decisionValues.forecasting.unexpected_field', 'surprise')
        ->call('saveDraft', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting.unexpected_field']);
});

it('rejects missing required fields', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting');

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    )->set('decisionValues.forecasting.forecast_confidence', '')
        ->call('submitDecision', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting.forecast_confidence']);
});

it('blocks disabled categories from draft save and submit', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting', false);

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    )->call('saveDraft', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting']);

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    )->call('submitDecision', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting']);
});

it('blocks read-only categories from draft save and submit', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('pricing', true, true);

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitPricingValues(),
    )->call('saveDraft', 'pricing')
        ->assertHasErrors(['decisionValues.pricing']);

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitPricingValues(),
    )->call('submitDecision', 'pricing')
        ->assertHasErrors(['decisionValues.pricing']);
});

it('blocks save and submit if the quarter is no longer open', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting');

    $component = decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    );

    CourseQuarter::query()->whereKey($quarter->id)->update(['state' => CourseQuarterState::CLOSED->value]);

    $component->call('saveDraft', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting']);
});

it('blocks save and submit if the course is no longer active', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting');

    $component = decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    );

    Course::query()->whereKey($course->id)->update(['state' => CourseState::DEPLOYED_TO_STUDENTS->value]);

    $component->call('submitDecision', 'forecasting')
        ->assertHasErrors(['decisionValues.forecasting']);
});

it('derives the firm from the authenticated student enrollment when saving decisions', function () {
    $studentA = decisionDraftSubmitUser(RoleName::STUDENT);
    $studentB = decisionDraftSubmitUser(RoleName::STUDENT);
    $course = decisionDraftSubmitCourse();
    $quarter = decisionDraftSubmitQuarter($course);
    $firmA = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Firm A']);
    $firmB = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Firm B']);
    decisionDraftSubmitAssignStudent($studentA, $course, $firmA);
    decisionDraftSubmitAssignStudent($studentB, $course, $firmB);
    decisionDraftSubmitEnable($course, 'forecasting');

    FirmQuarterDecision::factory()->forCourseQuarter($quarter)->forFirm($firmA)->create([
        'category' => 'forecasting',
        'decisions' => [
            'forecast_p1_r1' => 1,
            'forecast_p2_r1' => 2,
            'forecast_confidence' => 'low',
        ],
    ]);

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($studentB, $course, $quarter),
        decisionDraftSubmitForecastingValues(333, 444, 'high'),
    )->call('saveDraft', 'forecasting')->assertHasNoErrors();

    expect(FirmQuarterDecision::query()->where('firm_id', $firmA->id)->firstOrFail()->decisions['forecast_p1_r1'])->toBe(1)
        ->and(FirmQuarterDecision::query()->where('firm_id', $firmB->id)->firstOrFail()->decisions['forecast_p1_r1'])->toBe(333);
});

it('denies faculty and admin users unless they also have a valid student enrollment', function () {
    $faculty = decisionDraftSubmitUser(RoleName::FACULTY);
    $admin = decisionDraftSubmitUser(RoleName::ADMIN);
    $multiRoleStudent = decisionDraftSubmitUser(RoleName::ADMIN, RoleName::STUDENT);
    $course = decisionDraftSubmitCourse();
    $quarter = decisionDraftSubmitQuarter($course);
    decisionDraftSubmitAssignStudent($multiRoleStudent, $course);
    decisionDraftSubmitEnable($course, 'forecasting');

    Livewire::actingAs($faculty)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertForbidden();

    Livewire::actingAs($admin)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertForbidden();

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($multiRoleStudent, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    )->call('submitDecision', 'forecasting')->assertHasNoErrors();
});

it('logs decision state activity for drafts and submits', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('forecasting');

    $component = decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitForecastingValues(),
    );

    $component->call('saveDraft', 'forecasting')->assertHasNoErrors();
    $component->call('submitDecision', 'forecasting')->assertHasNoErrors();

    expect(Activity::query()->where('log_name', 'decision_state')->where('properties->source', 'draft')->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'decision_state')->where('properties->source', 'submit')->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'decision_state')->where('properties->course_id', $course->id)->count())->toBe(2);
});

it('does not create engine result or statement rows when saving or submitting decisions', function () {
    ['student' => $student, 'course' => $course, 'quarter' => $quarter] = decisionDraftSubmitSetup('pricing');

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitPricingValues(),
    )->call('saveDraft', 'pricing')->assertHasNoErrors();

    decisionDraftSubmitSetValues(
        decisionDraftSubmitComponent($student, $course, $quarter),
        decisionDraftSubmitPricingValues(550, 900, 'aggressive'),
    )->call('submitDecision', 'pricing')->assertHasNoErrors();

    expect(decisionDraftSubmitTableCount('engine_results'))->toBe(0)
        ->and(decisionDraftSubmitTableCount('statements'))->toBe(0)
        ->and(decisionDraftSubmitTableCount('certifications'))->toBe(0);
});

