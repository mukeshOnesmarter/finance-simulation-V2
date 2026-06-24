<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\AcquisitionBid;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CfxFinancingImpact;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxFinancingImpactService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxFinancingImpactService(): CfxFinancingImpactService
{
    return app(CfxFinancingImpactService::class);
}

function cfxFinancingScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxFinancingCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxFinancingCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxFinancingScenario())->create([
        'name' => 'CFX Financing Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxFinancingQuarter(Course $course, int $quarterNumber): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
    ]);
}

function cfxFinancingFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxFinancingBid(Course $course, Firm $bidder, ?Firm $target, ?string $method = 'debt', ?float $amount = 10000000.0, bool $locked = true): AcquisitionBid
{
    return AcquisitionBid::query()->create([
        'course_id' => $course->id,
        'bidding_firm_id' => $bidder->id,
        'target_firm_id' => $target?->id,
        'bid_amount' => $amount,
        'financing_method' => $method,
        'reasoning_weakness_signals' => $amount === null ? null : 'Weakness Signals response text.',
        'reasoning_hidden_value' => $amount === null ? null : 'Hidden Value response text.',
        'reasoning_accounting_elections' => $amount === null ? null : 'Accounting Elections response text.',
        'reasoning_valuation_method' => $amount === null ? null : 'Valuation Method and Assumptions response text.',
        'submitted_at' => $amount === null ? null : now(),
        'locked_at' => $locked ? now() : null,
    ]);
}

function cfxFinancingOpeningBalanceSheet(array $overrides = []): array
{
    return array_merge([
        'cash' => 20000000.0,
        'current_debt' => 3000000.0,
        'long_term_debt' => 12000000.0,
        'common_equity' => 45000000.0,
        'borrowing_limit' => 50000000.0,
    ], $overrides);
}

function cfxFinancingFixture(?string $method = 'debt', ?float $amount = 10000000.0): array
{
    $course = cfxFinancingCourse();
    $postBidQuarter = cfxFinancingQuarter($course, 11);
    $bidder = cfxFinancingFirm($course, 1, 'Atlas Components');
    $target = cfxFinancingFirm($course, 2, 'Beacon Systems');
    $bid = cfxFinancingBid($course, $bidder, $target, $method, $amount);

    return [$course, $postBidQuarter, $bidder, $target, $bid];
}

it('creates the cfx financing impacts schema', function () {
    [$course, $postBidQuarter, $bidder, , $bid] = cfxFinancingFixture();

    $impact = cfxFinancingImpactService()->applyFinancingImpact($bid, $postBidQuarter, cfxFinancingOpeningBalanceSheet());

    expect($impact)->toBeInstanceOf(CfxFinancingImpact::class)
        ->and($impact->course_id)->toBe($course->id)
        ->and($impact->firm_id)->toBe($bidder->id)
        ->and($impact->courseQuarter->id)->toBe($postBidQuarter->id)
        ->and($impact->acquisitionBid->id)->toBe($bid->id);
});

it('debt financing splits ten million bid into current and long term debt', function () {
    $impact = cfxFinancingImpactService()->computeDebtFinancingImpact(10000000.0, cfxFinancingOpeningBalanceSheet([
        'current_debt' => 0,
        'long_term_debt' => 0,
    ]));

    expect((float) $impact['current_debt_after'])->toBe(1000000.0)
        ->and((float) $impact['long_term_debt_after'])->toBe(9000000.0);
});

it('equity financing increases common equity by the full bid amount', function () {
    $impact = cfxFinancingImpactService()->computeEquityFinancingImpact(10000000.0, cfxFinancingOpeningBalanceSheet([
        'common_equity' => 45000000.0,
    ]));

    expect((float) $impact['common_equity_after'])->toBe(55000000.0)
        ->and((float) $impact['current_debt_after'])->toBe(3000000.0)
        ->and((float) $impact['long_term_debt_after'])->toBe(12000000.0);
});

it('cash financing with sufficient cash decreases cash and creates no auto draw', function () {
    $impact = cfxFinancingImpactService()->computeCashFinancingImpact(10000000.0, cfxFinancingOpeningBalanceSheet([
        'cash' => 20000000.0,
    ]));

    expect((float) $impact['cash_after'])->toBe(10000000.0)
        ->and((float) $impact['auto_draw_amount'])->toBe(0.0)
        ->and($impact['distress_mode'])->toBeFalse();
});

it('cash financing with insufficient cash triggers auto draw', function () {
    $impact = cfxFinancingImpactService()->computeCashFinancingImpact(10000000.0, cfxFinancingOpeningBalanceSheet([
        'cash' => 10500000.0,
        'current_debt' => 0,
        'long_term_debt' => 0,
    ]));

    expect((float) $impact['cash_after'])->toBe(1000000.0)
        ->and((float) $impact['auto_draw_amount'])->toBe(500000.0)
        ->and($impact['distress_mode'])->toBeFalse();
});

it('auto draw splits into current and long term debt', function () {
    $impact = cfxFinancingImpactService()->computeCashFinancingImpact(10000000.0, cfxFinancingOpeningBalanceSheet([
        'cash' => 10500000.0,
        'current_debt' => 1000000.0,
        'long_term_debt' => 2000000.0,
    ]));

    expect((float) $impact['auto_draw_amount'])->toBe(500000.0)
        ->and((float) $impact['current_debt_after'])->toBe(1050000.0)
        ->and((float) $impact['long_term_debt_after'])->toBe(2450000.0);
});

it('cash financing beyond borrowing capacity sets distress mode true', function () {
    $impact = cfxFinancingImpactService()->computeCashFinancingImpact(10000000.0, cfxFinancingOpeningBalanceSheet([
        'cash' => 1000000.0,
        'current_debt' => 1000000.0,
        'long_term_debt' => 1000000.0,
        'borrowing_limit' => 4000000.0,
    ]));

    expect((float) $impact['auto_draw_amount'])->toBe(2000000.0)
        ->and((float) $impact['cash_after'])->toBe(-7000000.0)
        ->and($impact['distress_mode'])->toBeTrue();
});

it('no bid record produces a safe zero financing impact', function () {
    [, $postBidQuarter, , , $bid] = cfxFinancingFixture(null, null);

    $impact = cfxFinancingImpactService()->applyFinancingImpact($bid, $postBidQuarter, cfxFinancingOpeningBalanceSheet());

    expect($impact->financing_method)->toBeNull()
        ->and((float) $impact->bid_amount)->toBe(0.0)
        ->and((float) $impact->cash_before)->toBe(20000000.0)
        ->and((float) $impact->cash_after)->toBe(20000000.0)
        ->and((float) $impact->auto_draw_amount)->toBe(0.0)
        ->and($impact->distress_mode)->toBeFalse();
});

it('invalid financing method is rejected', function () {
    [, $postBidQuarter, , , $bid] = cfxFinancingFixture('convertible-notes');

    expect(fn () => cfxFinancingImpactService()->applyFinancingImpact($bid, $postBidQuarter, cfxFinancingOpeningBalanceSheet()))
        ->toThrow(InvalidArgumentException::class, 'Unsupported CFX financing method: convertible-notes.');
});

it('non CFX course is rejected', function () {
    $course = cfxFinancingCourse(cfxFinancingCfScenario());
    $postBidQuarter = cfxFinancingQuarter($course, 11);
    $bidder = cfxFinancingFirm($course, 1, 'Atlas Components');
    $target = cfxFinancingFirm($course, 2, 'Beacon Systems');
    $bid = cfxFinancingBid($course, $bidder, $target);

    expect(fn () => cfxFinancingImpactService()->applyFinancingImpact($bid, $postBidQuarter, cfxFinancingOpeningBalanceSheet()))
        ->toThrow(InvalidArgumentException::class, 'CFX financing impact is available only for CFX courses.');
});

it('non Post-Bid quarter is rejected', function () {
    [$course, , , , $bid] = cfxFinancingFixture();
    $adversarialQuarter = cfxFinancingQuarter($course, 10);

    expect(fn () => cfxFinancingImpactService()->applyFinancingImpact($bid, $adversarialQuarter, cfxFinancingOpeningBalanceSheet()))
        ->toThrow(InvalidArgumentException::class, 'Financing impact can only be applied to the first Post-Bid quarter.');
});

it('first Post-Bid quarter is accepted', function () {
    [, $postBidQuarter, , , $bid] = cfxFinancingFixture();

    $impact = cfxFinancingImpactService()->applyFinancingImpact($bid, $postBidQuarter, cfxFinancingOpeningBalanceSheet());

    expect($impact->course_quarter_id)->toBe($postBidQuarter->id);
});

it('rerunning same bid and quarter is idempotent and does not duplicate record', function () {
    [, $postBidQuarter, , , $bid] = cfxFinancingFixture('equity');
    $first = cfxFinancingImpactService()->applyFinancingImpact($bid, $postBidQuarter, cfxFinancingOpeningBalanceSheet([
        'common_equity' => 1000000.0,
    ]));
    $second = cfxFinancingImpactService()->applyFinancingImpact($bid, $postBidQuarter, cfxFinancingOpeningBalanceSheet([
        'common_equity' => 2000000.0,
    ]));

    expect($second->id)->toBe($first->id)
        ->and(CfxFinancingImpact::query()->count())->toBe(1)
        ->and((float) $second->common_equity_after)->toBe(12000000.0);
});

it('applyAllForCourse processes multiple locked bids', function () {
    $course = cfxFinancingCourse();
    $postBidQuarter = cfxFinancingQuarter($course, 11);
    $firmA = cfxFinancingFirm($course, 1, 'Atlas Components');
    $firmB = cfxFinancingFirm($course, 2, 'Beacon Systems');
    $target = cfxFinancingFirm($course, 3, 'Cobalt Manufacturing');
    cfxFinancingBid($course, $firmA, $target, 'debt', 10000000.0, locked: true);
    cfxFinancingBid($course, $firmB, $target, 'equity', 5000000.0, locked: true);
    cfxFinancingBid($course, $target, $firmA, 'cash', 2500000.0, locked: false);

    $impacts = cfxFinancingImpactService()->applyAllForCourse($course, $postBidQuarter);

    expect($impacts)->toHaveCount(2)
        ->and(CfxFinancingImpact::query()->count())->toBe(2)
        ->and($impacts->pluck('firm_id')->all())->toBe([$firmA->id, $firmB->id]);
});

it('target company balance sheet is not affected or merged into the impact record', function () {
    [, $postBidQuarter, $bidder, $target, $bid] = cfxFinancingFixture('debt');

    $impact = cfxFinancingImpactService()->applyFinancingImpact($bid, $postBidQuarter, cfxFinancingOpeningBalanceSheet([
        'cash' => 12300000.0,
    ]));

    expect($impact->firm_id)->toBe($bidder->id)
        ->and($impact->firm_id)->not->toBe($target->id)
        ->and((float) $impact->cash_before)->toBe(12300000.0);
});

it('records applied actor for audit when provided', function () {
    [, $postBidQuarter, , , $bid] = cfxFinancingFixture('cash');
    $actor = User::factory()->create();

    $impact = cfxFinancingImpactService()->applyFinancingImpact($bid, $postBidQuarter, cfxFinancingOpeningBalanceSheet(), $actor);

    expect($impact->applied_by_user_id)->toBe($actor->id)
        ->and($impact->applied_at)->not->toBeNull();
});
