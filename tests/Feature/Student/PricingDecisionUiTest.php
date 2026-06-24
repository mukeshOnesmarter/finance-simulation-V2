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

function pricingDecisionUiUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function pricingDecisionUiScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function pricingDecisionUiCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => pricingDecisionUiScenario()->id,
        'name' => 'Pricing Decisions Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function pricingDecisionUiQuarter(Course $course): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => CourseQuarterState::OPEN,
    ]);
}

function pricingDecisionUiAssignStudent(User $student, Course $course): Firm
{
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Pricing Firm']);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);

    return $firm;
}

function pricingDecisionUiCategory(Course $course, string $code): ScenarioDecisionCategory
{
    return ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->where('code', $code)
        ->firstOrFail();
}

function pricingDecisionUiEnable(Course $course, string $code, bool $enabled = true): CourseQuarterDecisionEnabled
{
    return CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => pricingDecisionUiCategory($course, $code)->id,
        'enabled' => $enabled,
        'read_only' => false,
    ]);
}

function pricingDecisionUiTableCount(string $table): int
{
    return Schema::hasTable($table) ? DB::table($table)->count() : 0;
}

it('renders pricing tab and fields from scenario input fields when enabled', function () {
    $student = pricingDecisionUiUser(RoleName::STUDENT);
    $course = pricingDecisionUiCourse();
    $quarter = pricingDecisionUiQuarter($course);
    pricingDecisionUiAssignStudent($student, $course);
    pricingDecisionUiEnable($course, 'pricing');

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Pricing')
        ->assertSee('P1 Price — R1 (Northeast)')
        ->assertSee('P1 Price — R2 (Central)')
        ->assertSee('P1 Price — R3 (West)')
        ->assertSee('P2 Price — R1 (Northeast)')
        ->assertSee('P2 Price — R2 (Central)')
        ->assertSee('P2 Price — R3 (West)')
        ->assertSee('Discount Policy')
        ->assertSee('Selling price for P1 in the Northeast region. Default from scenario base price.')
        ->assertSee('Selling price for P2 in the West region. Default from scenario base price.')
        ->assertSee('Select the discount posture for this quarter.')
        ->assertSee('Save changes')
        ->assertSee('Submit final');
});

it('renders price fields as numeric inputs with defaults from scenario parameters', function () {
    $student = pricingDecisionUiUser(RoleName::STUDENT);
    $course = pricingDecisionUiCourse();
    $quarter = pricingDecisionUiQuarter($course);
    pricingDecisionUiAssignStudent($student, $course);
    pricingDecisionUiEnable($course, 'pricing');

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSet('decisionValues.pricing.price_p1_r1', 500)
        ->assertSet('decisionValues.pricing.price_p1_r2', 500)
        ->assertSet('decisionValues.pricing.price_p1_r3', 500)
        ->assertSet('decisionValues.pricing.price_p2_r1', 850)
        ->assertSet('decisionValues.pricing.price_p2_r2', 850)
        ->assertSet('decisionValues.pricing.price_p2_r3', 850);

    $html = $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('name="price_p1_r1"')
        ->and($html)->toContain('name="price_p1_r2"')
        ->and($html)->toContain('name="price_p1_r3"')
        ->and($html)->toContain('name="price_p2_r1"')
        ->and($html)->toContain('name="price_p2_r2"')
        ->and($html)->toContain('name="price_p2_r3"')
        ->and($html)->toContain('type="number"')
        ->and($html)->toContain('min="0"');
});

it('renders discount policy as a dropdown with allowed values and default none', function () {
    $student = pricingDecisionUiUser(RoleName::STUDENT);
    $course = pricingDecisionUiCourse();
    $quarter = pricingDecisionUiQuarter($course);
    pricingDecisionUiAssignStudent($student, $course);
    pricingDecisionUiEnable($course, 'pricing');

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSet('decisionValues.pricing.discount_policy', 'none');

    $html = $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('name="discount_policy"')
        ->and($html)->toContain('value="none"')
        ->and($html)->toContain('value="moderate"')
        ->and($html)->toContain('value="aggressive"');
});

it('does not render the pricing tab when pricing is disabled', function () {
    $student = pricingDecisionUiUser(RoleName::STUDENT);
    $course = pricingDecisionUiCourse(['name' => 'Disabled Price Course']);
    $quarter = pricingDecisionUiQuarter($course);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Disabled Price Firm']);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
    pricingDecisionUiEnable($course, 'pricing', false);

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertDontSee('Pricing')
        ->assertSee('No decision categories are enabled for this quarter yet.');
});

it('does not create decision engine result or statement records when rendering pricing fields', function () {
    $student = pricingDecisionUiUser(RoleName::STUDENT);
    $course = pricingDecisionUiCourse();
    $quarter = pricingDecisionUiQuarter($course);
    pricingDecisionUiAssignStudent($student, $course);
    pricingDecisionUiEnable($course, 'pricing');

    expect(FirmQuarterDecision::query()->count())->toBe(0);

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('P1 Price — R1 (Northeast)');

    expect(FirmQuarterDecision::query()->count())->toBe(0)
        ->and(pricingDecisionUiTableCount('engine_results'))->toBe(0)
        ->and(pricingDecisionUiTableCount('statements'))->toBe(0);
});

