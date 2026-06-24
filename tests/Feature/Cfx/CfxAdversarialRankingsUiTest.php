<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Faculty\Courses\Cfx\AdversarialRankings;
use App\Models\AcquisitionBid;
use App\Models\BidScore;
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

function cfxRankingsFaculty(): User
{
    $faculty = User::factory()->create(['name' => 'Rankings Faculty']);
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxRankingsStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxRankingsScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxRankingsCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxRankingsCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxRankingsScenario())->create([
        'name' => 'CFX Rankings Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxRankingsAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxRankingsFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxRankingsBid(Course $course, Firm $bidder, Firm $target, float $amount = 1000.0, string $financing = 'debt'): AcquisitionBid
{
    return AcquisitionBid::query()->create([
        'course_id' => $course->id,
        'bidding_firm_id' => $bidder->id,
        'target_firm_id' => $target->id,
        'bid_amount' => $amount,
        'financing_method' => $financing,
        'reasoning_weakness_signals' => 'Weakness Signals response text.',
        'reasoning_hidden_value' => 'Hidden Value response text.',
        'reasoning_accounting_elections' => 'Accounting Elections response text.',
        'reasoning_valuation_method' => 'Valuation Method and Assumptions response text.',
        'submitted_at' => now(),
    ]);
}

function cfxRankingsScore(AcquisitionBid $bid, ?float $proximity = 80.0, ?float $reasoning = 70.0, ?float $composite = 74.0): BidScore
{
    return BidScore::query()->create([
        'bid_id' => $bid->id,
        'proximity_score' => $proximity,
        'reasoning_quality_score' => $reasoning,
        'composite_score' => $composite,
        'proximity_weight' => 0.4,
        'reasoning_weight' => 0.6,
    ]);
}

function cfxRankingsValuation(Course $course, Firm $target, float $baseline = 1000.0, ?float $adjusted = null): IntrinsicValuation
{
    return IntrinsicValuation::query()->create([
        'course_id' => $course->id,
        'target_firm_id' => $target->id,
        'baseline_value' => $baseline,
        'faculty_adjustment_amount' => $adjusted === null ? 0.0 : $adjusted - $baseline,
        'faculty_adjustment_rationale' => 'No adjustment',
        'adjusted_value' => $adjusted ?? $baseline,
        'dcf_inputs_snapshot' => [],
        'computed_at' => now(),
    ]);
}

function cfxRankingsFixture(bool $withBid = true, ?Scenario $scenario = null): array
{
    $faculty = cfxRankingsFaculty();
    $course = cfxRankingsCourse($scenario);
    cfxRankingsAssignFaculty($course, $faculty);
    $bidder = cfxRankingsFirm($course, 1, 'Atlas Components');
    $target = cfxRankingsFirm($course, 2, 'Beacon Systems');
    $bid = $withBid ? cfxRankingsBid($course, $bidder, $target, 1250.0, 'debt') : null;

    return [$faculty, $course, $bidder, $target, $bid];
}

it('blocks adversarial rankings UI for non CFX courses safely', function () {
    [$faculty, $course] = cfxRankingsFixture(withBid: false, scenario: cfxRankingsCfScenario());

    Livewire::actingAs($faculty)
        ->test(AdversarialRankings::class, ['course' => $course])
        ->assertOk()
        ->assertSee('CFX adversarial rankings are available only for CFX courses.');
});

it('shows empty state when no submitted bids exist', function () {
    [$faculty, $course] = cfxRankingsFixture(withBid: false);

    Livewire::actingAs($faculty)
        ->test(AdversarialRankings::class, ['course' => $course])
        ->assertOk()
        ->assertSee('No submitted bids are available.');
});

it('serves the faculty adversarial rankings route for assigned faculty', function () {
    [$faculty, $course] = cfxRankingsFixture(withBid: false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.cfx.adversarial-rankings', $course))
        ->assertOk()
        ->assertSee('Adversarial Rankings');
});

it('lists submitted bids with bidder target bid amount financing and submitted timestamp', function () {
    [$faculty, $course, , $target, $bid] = cfxRankingsFixture();
    cfxRankingsValuation($course, $target, 1000.0);
    cfxRankingsScore($bid);

    Livewire::actingAs($faculty)
        ->test(AdversarialRankings::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Atlas Components')
        ->assertSee('Beacon Systems')
        ->assertSee('$1,250.00')
        ->assertSee('debt')
        ->assertSee($bid->submitted_at->format('Y-m-d H:i'));
});

it('shows adjusted ground truth proximity reasoning composite and weights', function () {
    [$faculty, $course, , $target, $bid] = cfxRankingsFixture();
    cfxRankingsValuation($course, $target, 1000.0, 1125.0);
    cfxRankingsScore($bid, 91.25, 82.5, 86.0);

    Livewire::actingAs($faculty)
        ->test(AdversarialRankings::class, ['course' => $course])
        ->assertSee('$1,125.00')
        ->assertSee('91.25')
        ->assertSee('82.50')
        ->assertSee('86.00')
        ->assertSee('Proximity 40%')
        ->assertSee('Reasoning 60%');
});

it('sorts bids by composite score descending and displays rank order', function () {
    [$faculty, $course, $firmA, $targetA, $bidA] = cfxRankingsFixture();
    $firmB = cfxRankingsFirm($course, 3, 'Beacon Capital');
    $targetB = cfxRankingsFirm($course, 4, 'Gamma Manufacturing');
    $bidB = cfxRankingsBid($course, $firmB, $targetB, 1500.0, 'equity');
    cfxRankingsValuation($course, $targetA, 1000.0);
    cfxRankingsValuation($course, $targetB, 1400.0);
    cfxRankingsScore($bidA, 80.0, 70.0, 74.0);
    cfxRankingsScore($bidB, 90.0, 95.0, 93.0);

    Livewire::actingAs($faculty)
        ->test(AdversarialRankings::class, ['course' => $course])
        ->assertSeeInOrder(['#1', 'Beacon Capital', '93.00', '#2', 'Atlas Components', '74.00']);
});

it('shows safe missing states for absent ground truth and scores', function () {
    [$faculty, $course] = cfxRankingsFixture();

    Livewire::actingAs($faculty)
        ->test(AdversarialRankings::class, ['course' => $course])
        ->assertSee('Ground truth not available')
        ->assertSee('Not scored')
        ->assertSee('Not recorded');
});

it('recalculate scores action populates proximity and composite scores', function () {
    [$faculty, $course, , $target, $bid] = cfxRankingsFixture();
    cfxRankingsValuation($course, $target, 1000.0);
    BidScore::query()->create([
        'bid_id' => $bid->id,
        'reasoning_quality_score' => 80.0,
    ]);

    Livewire::actingAs($faculty)
        ->test(AdversarialRankings::class, ['course' => $course])
        ->call('recalculateScores')
        ->assertHasNoErrors()
        ->assertSee('Scores recalculated')
        ->assertSee('80.00')
        ->assertSee('40%')
        ->assertSee('60%');

    $score = BidScore::query()->where('bid_id', $bid->id)->firstOrFail();

    expect($score->proximity_score)->not->toBeNull()
        ->and($score->composite_score)->not->toBeNull()
        ->and((float) $score->reasoning_quality_score)->toBe(80.0);
});

it('blocks student access to faculty adversarial rankings route', function () {
    $student = cfxRankingsStudent();
    [, $course, $bidder] = cfxRankingsFixture();
    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'assigned_to_firm_id' => $bidder->id,
    ]);

    $this->actingAs($student)
        ->get(route('faculty.courses.cfx.adversarial-rankings', $course))
        ->assertForbidden();
});

it('does not expose publication post bid final score or raw payload content', function () {
    [$faculty, $course, , $target, $bid] = cfxRankingsFixture();
    cfxRankingsValuation($course, $target, 1000.0);
    cfxRankingsScore($bid);

    Livewire::actingAs($faculty)
        ->test(AdversarialRankings::class, ['course' => $course])
        ->assertDontSee('Publish Rankings')
        ->assertDontSee('Post-Bid')
        ->assertDontSee('Final CFX Score')
        ->assertDontSee('dcf_inputs_snapshot')
        ->assertDontSee('reasoning_grades_by_section');
});
