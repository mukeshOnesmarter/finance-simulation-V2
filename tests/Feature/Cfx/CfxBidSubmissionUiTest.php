<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Student\Cfx\BidSubmission;
use App\Models\AcquisitionBid;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxBidSubmissionService;
use App\Services\Cfx\CfxTargetAnalysisWorkspaceService;
use App\Services\Cfx\CfxTransitionService;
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

function cfxBidUiStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxBidUiScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxBidUiCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxBidUiCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxBidUiScenario())->create([
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxBidUiFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxBidUiEnroll(User $student, Course $course, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
}

function cfxBidUiQuarter(Course $course, int $quarterNumber, CourseQuarterState $state = CourseQuarterState::OPEN): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => $state === CourseQuarterState::OPEN ? now() : null,
        'closed_at' => $state === CourseQuarterState::CLOSED ? now() : null,
    ]);
}

function cfxBidUiDisclose(Course $course): void
{
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);
}

function cfxBidUiFixture(bool $disclosed = true, ?Scenario $scenario = null, int $quarterNumber = 10, CourseQuarterState $quarterState = CourseQuarterState::OPEN): array
{
    $student = cfxBidUiStudent();
    $course = cfxBidUiCourse($scenario);
    $biddingFirm = cfxBidUiFirm($course, 1, 'Bidder Firm');
    $targetAlpha = cfxBidUiFirm($course, 2, 'Target Alpha');
    $targetBeta = cfxBidUiFirm($course, 3, 'Target Beta');
    $otherCourse = cfxBidUiCourse();
    cfxBidUiFirm($otherCourse, 9, 'Other Course Target');
    cfxBidUiEnroll($student, $course, $biddingFirm);
    $quarter = cfxBidUiQuarter($course, $quarterNumber, $quarterState);

    if ($disclosed) {
        cfxBidUiDisclose($course);
    }

    return [$student, $course->refresh(), $biddingFirm, $targetAlpha, $targetBeta, $quarter];
}

function cfxBidUiComponent(User $student): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($student)->test(BidSubmission::class);
}

function cfxBidUiPayload(array $overrides = []): array
{
    return array_merge([
        'bidAmount' => '1200000',
        'financingMethod' => 'debt',
        'reasoning.weakness_signals' => 'Margins weaken under penalties.',
        'reasoning.hidden_value' => 'Capacity creates hidden upside.',
        'reasoning.accounting_elections' => 'LIFO reserve affects comparability.',
        'reasoning.valuation_method_assumptions' => 'Use conservative EBITDA multiple.',
    ], $overrides);
}

function cfxBidUiSubmit(\Livewire\Features\SupportTesting\Testable $component, array $overrides = []): \Livewire\Features\SupportTesting\Testable
{
    foreach (cfxBidUiPayload($overrides) as $key => $value) {
        $component->set($key, $value);
    }

    return $component->call('submitBid');
}

it('registers the approved student CFX bid submission route', function () {
    expect(route('student.cfx.bid-submission'))->toContain('/student/cfx/bid-submission');
});

it('shows unavailable state for non CFX students', function () {
    [$student] = cfxBidUiFixture(scenario: cfxBidUiCfScenario());

    cfxBidUiComponent($student)
        ->assertSee('Bid submission is available only during the final Adversarial Phase quarter.')
        ->assertDontSee('Submit bid');
});

it('shows unavailable state before disclosure', function () {
    [$student] = cfxBidUiFixture(disclosed: false);

    cfxBidUiComponent($student)
        ->assertSee('Bid submission is available only during the final Adversarial Phase quarter.')
        ->assertDontSee('Submit bid');
});

it('shows unavailable state before final adversarial quarter', function () {
    [$student] = cfxBidUiFixture(quarterNumber: 9);

    cfxBidUiComponent($student)
        ->assertSee('Bid submission is available only during the final Adversarial Phase quarter.')
        ->assertDontSee('Submit bid');
});

it('shows the bid form during the final adversarial quarter', function () {
    [$student] = cfxBidUiFixture();

    cfxBidUiComponent($student)
        ->assertSee('Bid amount')
        ->assertSee('Financing method')
        ->assertSee('Weakness Signals')
        ->assertSee('Hidden Value')
        ->assertSee('Accounting Elections')
        ->assertSee('Valuation Method and Assumptions')
        ->assertSee('Submit bid');
});

it('scopes target selector to same course rivals only', function () {
    [$student] = cfxBidUiFixture();

    cfxBidUiComponent($student)
        ->assertSee('Target Alpha')
        ->assertSee('Target Beta')
        ->assertDontSee('Bidder Firm</button>', false)
        ->assertDontSee('Other Course Target');
});

it('prefills reasoning sections from selected target analysis draft', function () {
    [$student, $course, $biddingFirm, , $targetBeta] = cfxBidUiFixture();

    app(CfxTargetAnalysisWorkspaceService::class)->saveDraft($course->refresh(), $biddingFirm, $targetBeta, [
        'weakness_signals' => 'Draft weakness.',
        'hidden_value' => 'Draft hidden value.',
        'accounting_elections' => 'Draft accounting.',
        'valuation_method_assumptions' => 'Draft valuation.',
    ], $student);

    cfxBidUiComponent($student)
        ->call('selectTarget', $targetBeta->id)
        ->assertSet('reasoning.weakness_signals', 'Draft weakness.')
        ->assertSet('reasoning.hidden_value', 'Draft hidden value.')
        ->assertSet('reasoning.accounting_elections', 'Draft accounting.')
        ->assertSet('reasoning.valuation_method_assumptions', 'Draft valuation.');
});

it('submits a valid bid and persists all fields', function () {
    [$student, $course, $biddingFirm, $targetAlpha] = cfxBidUiFixture();

    cfxBidUiSubmit(cfxBidUiComponent($student)->call('selectTarget', $targetAlpha->id))
        ->assertSee('Acquisition bid submitted.');

    $bid = AcquisitionBid::query()->firstOrFail();

    expect($bid->course_id)->toBe($course->id)
        ->and($bid->bidding_firm_id)->toBe($biddingFirm->id)
        ->and($bid->target_firm_id)->toBe($targetAlpha->id)
        ->and($bid->bid_amount)->toBe('1200000.00')
        ->and($bid->financing_method)->toBe('debt')
        ->and($bid->reasoning_weakness_signals)->toBe('Margins weaken under penalties.')
        ->and($bid->reasoning_hidden_value)->toBe('Capacity creates hidden upside.')
        ->and($bid->reasoning_accounting_elections)->toBe('LIFO reserve affects comparability.')
        ->and($bid->reasoning_valuation_method)->toBe('Use conservative EBITDA multiple.');
});

it('loads existing submitted bid and can resubmit before lock', function () {
    [$student, , , $targetAlpha, $targetBeta] = cfxBidUiFixture();

    cfxBidUiSubmit(cfxBidUiComponent($student)->call('selectTarget', $targetAlpha->id), [
        'bidAmount' => '1000000',
        'financingMethod' => 'cash',
    ]);

    cfxBidUiComponent($student)
        ->assertSee('Existing submitted bid loaded.')
        ->assertSee('Submitted bid summary')
        ->assertSee('1,000,000.00')
        ->assertSet('bidAmount', '1000000.00')
        ->assertSet('financingMethod', 'cash');

    cfxBidUiSubmit(cfxBidUiComponent($student)->call('selectTarget', $targetBeta->id), [
        'bidAmount' => '1750000',
        'financingMethod' => 'equity',
        'reasoning.weakness_signals' => 'Updated weakness.',
    ]);

    $bid = AcquisitionBid::query()->firstOrFail();

    expect(AcquisitionBid::query()->count())->toBe(1)
        ->and($bid->target_firm_id)->toBe($targetBeta->id)
        ->and($bid->bid_amount)->toBe('1750000.00')
        ->and($bid->financing_method)->toBe('equity')
        ->and($bid->reasoning_weakness_signals)->toBe('Updated weakness.');
});

it('shows validation error for missing bid amount', function () {
    [$student, , , $targetAlpha] = cfxBidUiFixture();

    cfxBidUiSubmit(cfxBidUiComponent($student)->call('selectTarget', $targetAlpha->id), [
        'bidAmount' => '',
    ])
        ->assertHasErrors(['submission'])
        ->assertSee('Bid amount must be numeric and greater than zero.');
});

it('rejects invalid financing method', function () {
    [$student, , , $targetAlpha] = cfxBidUiFixture();

    cfxBidUiSubmit(cfxBidUiComponent($student)->call('selectTarget', $targetAlpha->id), [
        'financingMethod' => 'crypto',
    ])
        ->assertHasErrors(['submission'])
        ->assertSee('Financing method must be debt, equity, or cash.');
});

it('shows validation error for missing reasoning section', function () {
    [$student, , , $targetAlpha] = cfxBidUiFixture();

    cfxBidUiSubmit(cfxBidUiComponent($student)->call('selectTarget', $targetAlpha->id), [
        'reasoning.hidden_value' => '',
    ])
        ->assertHasErrors(['submission'])
        ->assertSee('Hidden Value is required.');
});

it('renders locked bids read only and blocks component-level edits', function () {
    [$student, $course, $biddingFirm, $targetAlpha] = cfxBidUiFixture();
    $bid = app(CfxBidSubmissionService::class)->submitBid($course, $biddingFirm, $targetAlpha, [
        'bid_amount' => 1250000,
        'financing_method' => 'debt',
        'weakness_signals' => 'Locked weakness.',
        'hidden_value' => 'Locked hidden value.',
        'accounting_elections' => 'Locked accounting.',
        'valuation_method_assumptions' => 'Locked valuation.',
    ], $student);
    app(CfxBidSubmissionService::class)->lockBid($bid);

    cfxBidUiSubmit(cfxBidUiComponent($student)
        ->assertSee('This bid was locked')
        ->assertSee('Locked weakness.')
        ->assertDontSee('Existing submitted bid loaded.')
        ->set('bidAmount', '9999999'), [
            'reasoning.weakness_signals' => 'Should not persist.',
        ])
        ->assertHasErrors(['submission'])
        ->assertSee('CFX bid cannot be changed after it is locked.');

    expect(AcquisitionBid::query()->firstOrFail()->refresh()->bid_amount)->toBe('1250000.00')
        ->and(AcquisitionBid::query()->firstOrFail()->reasoning_weakness_signals)->toBe('Locked weakness.');
});

it('does not expose scoring dcf ranking grading post bid or engine controls', function () {
    [$student] = cfxBidUiFixture();

    cfxBidUiComponent($student)
        ->assertDontSee('DCF')
        ->assertDontSee('Scoring')
        ->assertDontSee('Score')
        ->assertDontSee('Ranking')
        ->assertDontSee('Faculty grading')
        ->assertDontSee('Post-Bid')
        ->assertDontSee('Run engine');
});
