<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Faculty\Courses\Cfx\ReasoningGrading;
use App\Models\AcquisitionBid;
use App\Models\BidScore;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Enrollment;
use App\Models\Firm;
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

function cfxReasoningUiFaculty(): User
{
    $faculty = User::factory()->create(['name' => 'Reasoning Faculty']);
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxReasoningUiStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxReasoningUiScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxReasoningUiCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxReasoningUiCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxReasoningUiScenario())->create([
        'name' => 'CFX Reasoning Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxReasoningUiAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxReasoningUiFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxReasoningUiBid(Course $course, Firm $bidder, Firm $target, float $amount = 1000.0): AcquisitionBid
{
    return AcquisitionBid::query()->create([
        'course_id' => $course->id,
        'bidding_firm_id' => $bidder->id,
        'target_firm_id' => $target->id,
        'bid_amount' => $amount,
        'financing_method' => 'debt',
        'reasoning_weakness_signals' => 'Weakness Signals response text.',
        'reasoning_hidden_value' => 'Hidden Value response text.',
        'reasoning_accounting_elections' => 'Accounting Elections response text.',
        'reasoning_valuation_method' => 'Valuation Method and Assumptions response text.',
        'submitted_at' => now(),
    ]);
}

function cfxReasoningUiFixture(bool $withBid = true, ?Scenario $scenario = null): array
{
    $faculty = cfxReasoningUiFaculty();
    $course = cfxReasoningUiCourse($scenario);
    cfxReasoningUiAssignFaculty($course, $faculty);
    $bidder = cfxReasoningUiFirm($course, 1, 'Atlas Components');
    $target = cfxReasoningUiFirm($course, 2, 'Beacon Systems');
    $bid = $withBid ? cfxReasoningUiBid($course, $bidder, $target, 1250.0) : null;

    return [$faculty, $course, $bidder, $target, $bid];
}

function cfxReasoningUiGrades(array $overrides = []): array
{
    return array_merge([
        'weakness_signals' => '80',
        'hidden_value' => '75',
        'accounting_elections' => '90',
        'valuation_method' => '85',
    ], $overrides);
}

it('blocks reasoning grading UI for non CFX courses safely', function () {
    [$faculty, $course] = cfxReasoningUiFixture(withBid: false, scenario: cfxReasoningUiCfScenario());

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->assertOk()
        ->assertSee('CFX reasoning grading is available only for CFX courses.');
});

it('shows empty state when no submitted bids exist', function () {
    [$faculty, $course] = cfxReasoningUiFixture(withBid: false);

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->assertOk()
        ->assertSee('No submitted bids are available for grading.');
});

it('serves the faculty reasoning grading route for assigned faculty', function () {
    [$faculty, $course] = cfxReasoningUiFixture(withBid: false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.cfx.reasoning-grading', $course))
        ->assertOk()
        ->assertSee('Reasoning Grading');
});

it('lists submitted bids with firm bid and financing details', function () {
    [$faculty, $course] = cfxReasoningUiFixture();

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Atlas Components')
        ->assertSee('Beacon Systems')
        ->assertSee('$1,250.00')
        ->assertSee('debt');
});

it('shows all four submitted reasoning sections', function () {
    [$faculty, $course] = cfxReasoningUiFixture();

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->assertSee('Weakness Signals response text.')
        ->assertSee('Hidden Value response text.')
        ->assertSee('Accounting Elections response text.')
        ->assertSee('Valuation Method and Assumptions response text.');
});

it('faculty can save four section grades', function () {
    [$faculty, $course, , , $bid] = cfxReasoningUiFixture();

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->set("grades.{$bid->id}", cfxReasoningUiGrades())
        ->call('saveGrades', $bid->id)
        ->assertHasNoErrors()
        ->assertSee('Saved')
        ->assertSee('82.50');

    $score = BidScore::query()->where('bid_id', $bid->id)->firstOrFail();

    expect((float) $score->reasoning_quality_score)->toBe(82.5)
        ->and($score->reasoning_grades_by_section)->toEqual([
            'weakness_signals' => 80.0,
            'hidden_value' => 75.0,
            'accounting_elections' => 90.0,
            'valuation_method' => 85.0,
        ]);
});

it('preserves existing proximity score after grading', function () {
    [$faculty, $course, , , $bid] = cfxReasoningUiFixture();
    BidScore::query()->create([
        'bid_id' => $bid->id,
        'proximity_score' => 91.25,
    ]);

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->set("grades.{$bid->id}", cfxReasoningUiGrades())
        ->call('saveGrades', $bid->id)
        ->assertHasNoErrors()
        ->assertSee('91.25');

    expect((float) BidScore::query()->where('bid_id', $bid->id)->firstOrFail()->proximity_score)->toBe(91.25);
});

it('shows validation error for missing grade', function () {
    [$faculty, $course, , , $bid] = cfxReasoningUiFixture();
    $grades = cfxReasoningUiGrades();
    unset($grades['hidden_value']);

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->set("grades.{$bid->id}", $grades)
        ->call('saveGrades', $bid->id)
        ->assertSee('Reasoning grade section hidden_value is required.');
});

it('shows validation error for grade below zero', function () {
    [$faculty, $course, , , $bid] = cfxReasoningUiFixture();

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->set("grades.{$bid->id}", cfxReasoningUiGrades(['weakness_signals' => '-1']))
        ->call('saveGrades', $bid->id)
        ->assertSee('Reasoning grade section weakness_signals must be at least 0.');
});

it('shows validation error for grade above one hundred', function () {
    [$faculty, $course, , , $bid] = cfxReasoningUiFixture();

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->set("grades.{$bid->id}", cfxReasoningUiGrades(['hidden_value' => '101']))
        ->call('saveGrades', $bid->id)
        ->assertSee('Reasoning grade section hidden_value must be at most 100.');
});

it('faculty can regrade and score updates', function () {
    [$faculty, $course, , , $bid] = cfxReasoningUiFixture();

    $component = Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->set("grades.{$bid->id}", cfxReasoningUiGrades())
        ->call('saveGrades', $bid->id)
        ->set("grades.{$bid->id}", cfxReasoningUiGrades([
            'weakness_signals' => '100',
            'hidden_value' => '100',
            'accounting_elections' => '100',
            'valuation_method' => '100',
        ]))
        ->call('saveGrades', $bid->id);

    $component->assertHasNoErrors()->assertSee('100.00');
    expect((float) BidScore::query()->where('bid_id', $bid->id)->firstOrFail()->reasoning_quality_score)->toBe(100.0);
});

it('records graded by faculty user', function () {
    [$faculty, $course, , , $bid] = cfxReasoningUiFixture();

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->set("grades.{$bid->id}", cfxReasoningUiGrades())
        ->call('saveGrades', $bid->id)
        ->assertSee('Reasoning Faculty');

    expect(BidScore::query()->where('bid_id', $bid->id)->firstOrFail()->graded_by_user_id)->toBe($faculty->id);
});

it('blocks student access to faculty reasoning grading route', function () {
    $student = cfxReasoningUiStudent();
    [, $course, $bidder] = cfxReasoningUiFixture();
    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'assigned_to_firm_id' => $bidder->id,
    ]);

    $this->actingAs($student)
        ->get(route('faculty.courses.cfx.reasoning-grading', $course))
        ->assertForbidden();
});

it('does not show composite score or rankings', function () {
    [$faculty, $course] = cfxReasoningUiFixture();

    Livewire::actingAs($faculty)
        ->test(ReasoningGrading::class, ['course' => $course])
        ->assertDontSee('Composite Score')
        ->assertDontSee('Rankings');
});
