<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Faculty\Courses\Cfx\GroundTruthAdjustments;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\IntrinsicValuation;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxGroundTruthUiFaculty(): User
{
    $faculty = User::factory()->create(['name' => 'Faculty Adjuster']);
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxGroundTruthUiStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxGroundTruthUiScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxGroundTruthUiCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxGroundTruthUiCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxGroundTruthUiScenario())->create([
        'name' => 'CFX Ground Truth Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxGroundTruthUiAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxGroundTruthUiFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxGroundTruthUiValuation(Course $course, Firm $firm, float $baselineValue = 1000.0): IntrinsicValuation
{
    return IntrinsicValuation::query()->create([
        'course_id' => $course->id,
        'target_firm_id' => $firm->id,
        'baseline_value' => $baselineValue,
        'faculty_adjustment_amount' => 0,
        'faculty_adjustment_rationale' => 'No adjustment',
        'adjusted_value' => $baselineValue,
        'dcf_inputs_snapshot' => ['historical_cash_flows' => [100, 110, 121]],
        'computed_at' => now(),
    ]);
}

function cfxGroundTruthUiLongRationale(): string
{
    return 'Faculty adjustment reflects verified operational risks and normalized strategic control assumptions.';
}

it('blocks ground truth UI for non CFX courses safely', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse(cfxGroundTruthUiCfScenario());
    cfxGroundTruthUiAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Ground truth adjustments are available only for CFX courses.');
});

it('shows empty state when no baseline valuations exist', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->assertOk()
        ->assertSee('No baseline valuations have been computed yet.');
});

it('serves the faculty ground truth route for assigned faculty', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.cfx.ground-truth', $course))
        ->assertOk()
        ->assertSee('Ground Truth Adjustments');
});

it('lists firms with baseline and adjusted ground truth values', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);
    $firmA = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    $firmB = cfxGroundTruthUiFirm($course, 2, 'Beacon Systems');
    cfxGroundTruthUiValuation($course, $firmA, 1000.0);
    cfxGroundTruthUiValuation($course, $firmB, 1250.0);

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Atlas Components')
        ->assertSee('Beacon Systems')
        ->assertSee('$1,000.00')
        ->assertSee('$1,250.00')
        ->assertSee('No adjustment');
});

it('shows existing adjusted value rationale timestamp and faculty actor', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $actor = User::factory()->create(['name' => 'Prior Faculty']);
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);
    $firm = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    $valuation = cfxGroundTruthUiValuation($course, $firm, 1000.0);
    $valuation->forceFill([
        'faculty_adjustment_amount' => 125,
        'faculty_adjustment_rationale' => cfxGroundTruthUiLongRationale(),
        'adjusted_value' => 1125,
        'adjusted_at' => now(),
        'adjusted_by_user_id' => $actor->id,
    ])->save();

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->assertOk()
        ->assertSee('$1,000.00')
        ->assertSee('$1,125.00')
        ->assertSee(cfxGroundTruthUiLongRationale())
        ->assertSee('Prior Faculty');
});

it('faculty can apply a positive adjustment', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);
    $firm = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    $valuation = cfxGroundTruthUiValuation($course, $firm, 1000.0);

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->set("adjustmentAmounts.{$valuation->id}", '150')
        ->set("rationales.{$valuation->id}", cfxGroundTruthUiLongRationale())
        ->call('saveAdjustment', $valuation->id)
        ->assertHasNoErrors()
        ->assertSee('Saved');

    $valuation->refresh();

    expect((float) $valuation->faculty_adjustment_amount)->toBe(150.0)
        ->and((float) $valuation->adjusted_value)->toBe(1150.0);
});

it('faculty can apply a negative adjustment', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);
    $firm = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    $valuation = cfxGroundTruthUiValuation($course, $firm, 1000.0);

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->set("adjustmentAmounts.{$valuation->id}", '-125')
        ->set("rationales.{$valuation->id}", cfxGroundTruthUiLongRationale())
        ->call('saveAdjustment', $valuation->id)
        ->assertHasNoErrors();

    expect((float) $valuation->refresh()->adjusted_value)->toBe(875.0);
});

it('zero adjustment stores no adjustment', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);
    $firm = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    $valuation = cfxGroundTruthUiValuation($course, $firm, 1000.0);

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->set("adjustmentAmounts.{$valuation->id}", '0')
        ->set("rationales.{$valuation->id}", 'Custom text should be ignored.')
        ->call('saveAdjustment', $valuation->id)
        ->assertHasNoErrors();

    expect($valuation->refresh()->faculty_adjustment_rationale)->toBe('No adjustment');
});

it('shows validation error for missing non-zero rationale', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);
    $firm = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    $valuation = cfxGroundTruthUiValuation($course, $firm, 1000.0);

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->set("adjustmentAmounts.{$valuation->id}", '25')
        ->set("rationales.{$valuation->id}", '')
        ->call('saveAdjustment', $valuation->id)
        ->assertSee('Faculty adjustment rationale is required for non-zero adjustments.');
});

it('shows validation error for short non-zero rationale', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);
    $firm = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    $valuation = cfxGroundTruthUiValuation($course, $firm, 1000.0);

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->set("adjustmentAmounts.{$valuation->id}", '25')
        ->set("rationales.{$valuation->id}", 'Too short.')
        ->call('saveAdjustment', $valuation->id)
        ->assertSee('Faculty adjustment rationale must be at least 50 characters.');
});

it('shows validation error when adjustment would make ground truth negative', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);
    $firm = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    $valuation = cfxGroundTruthUiValuation($course, $firm, 100.0);

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->set("adjustmentAmounts.{$valuation->id}", '-101')
        ->set("rationales.{$valuation->id}", cfxGroundTruthUiLongRationale())
        ->call('saveAdjustment', $valuation->id)
        ->assertSee('Adjusted ground truth value cannot be negative.');
});

it('clear adjustment resets adjusted value to baseline', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);
    $firm = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    $valuation = cfxGroundTruthUiValuation($course, $firm, 1000.0);
    $valuation->forceFill([
        'faculty_adjustment_amount' => 200,
        'faculty_adjustment_rationale' => cfxGroundTruthUiLongRationale(),
        'adjusted_value' => 1200,
    ])->save();

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->call('clearAdjustment', $valuation->id)
        ->assertHasNoErrors()
        ->assertSee('Saved');

    $valuation->refresh();

    expect((float) $valuation->faculty_adjustment_amount)->toBe(0.0)
        ->and((float) $valuation->adjusted_value)->toBe(1000.0)
        ->and($valuation->faculty_adjustment_rationale)->toBe('No adjustment');
});

it('records adjusted by faculty user', function () {
    $faculty = cfxGroundTruthUiFaculty();
    $course = cfxGroundTruthUiCourse();
    cfxGroundTruthUiAssignFaculty($course, $faculty);
    $firm = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    $valuation = cfxGroundTruthUiValuation($course, $firm, 1000.0);

    Livewire::actingAs($faculty)
        ->test(GroundTruthAdjustments::class, ['course' => $course])
        ->set("adjustmentAmounts.{$valuation->id}", '50')
        ->set("rationales.{$valuation->id}", cfxGroundTruthUiLongRationale())
        ->call('saveAdjustment', $valuation->id)
        ->assertSee('Faculty Adjuster');

    expect($valuation->refresh()->adjusted_by_user_id)->toBe($faculty->id);
});

it('blocks student access to faculty ground truth route', function () {
    $student = cfxGroundTruthUiStudent();
    $course = cfxGroundTruthUiCourse();
    $firm = cfxGroundTruthUiFirm($course, 1, 'Atlas Components');
    cfxGroundTruthUiValuation($course, $firm, 1000.0);
    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'assigned_to_firm_id' => $firm->id,
    ]);

    $this->actingAs($student)
        ->get(route('faculty.courses.cfx.ground-truth', $course))
        ->assertForbidden();
});
