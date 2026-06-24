<?php

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\Scenario;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

function manufacturingCashScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

function manufacturingCashParameters(array $overrides = []): array
{
    return array_merge(
        manufacturingCashScenario()->parameters
            ->mapWithKeys(fn ($parameter): array => [
                $parameter->parameter_key => $parameter->parameter_value['value'] ?? null,
            ])
            ->all(),
        $overrides,
    );
}

function manufacturingCashSyntheticContext(array $computed = [], array $parameterOverrides = []): array
{
    return [
        'inputs' => [
            'decisions' => [],
            'parameters' => manufacturingCashParameters($parameterOverrides),
        ],
        'computed' => array_merge([
            'net_revenue' => 1000000,
            'operating_income' => 500000,
            'net_income' => 1000000,
            'is_interest' => 500000,
            'is_tax' => 125000,
            'credit_tier' => 'Excellent',
            'borrowing_limit' => 100000000,
            'draw_rate' => 0.08,
            'period_depr' => 100000,
            'n3_lifo_chg' => 5000,
            'n6_war_close' => 10000,
            'n6_sl_close' => 20000,
            'n6_exc_close' => 30000,
            'bs_cash' => 51100000,
            'bs_ar' => 7500000,
            'bs_inventory' => 7000000,
            'bs_prepaid' => 0,
            'bs_ap' => 6300000,
            'bs_warranty_res' => 10000,
            'bs_sl_accrual' => 20000,
            'bs_excise' => 30000,
            'bs_curr_ltd' => 2500000,
            'bs_ltd' => 22500000,
            'bs_common' => 50000000,
            'bs_retained' => 36000000,
            'bs_curr_ni' => 1000000,
            'n4_disposal_proc' => 0,
        ], $computed),
    ];
}

function manufacturingCashInvokeWithContext(string $method, array &$context): mixed
{
    $reflection = new ReflectionMethod(ManufacturingCFEngine::class, $method);
    $reflection->setAccessible(true);

    $args = [&$context];

    return $reflection->invokeArgs(app(ManufacturingCFEngine::class), $args);
}

function manufacturingCashContext(int $firmCount = 1): array
{
    $course = Course::factory()->create([
        'scenario_id' => manufacturingCashScenario()->id,
        'name' => 'Manufacturing Cash Flow Course',
    ]);
    $quarter = CourseQuarter::factory()->for($course)->quarterNumber(1)->create();
    $firms = Firm::factory()
        ->count($firmCount)
        ->sequence(...array_map(fn (int $number): array => ['firm_number' => $number], range(1, $firmCount)))
        ->for($course)
        ->create();

    return compact('course', 'quarter', 'firms');
}

function manufacturingCashDecision(CourseQuarter $quarter, Firm $firm, string $category, array $decisions): void
{
    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => $category,
            'decisions' => $decisions,
        ]);
}

function manufacturingCashNotes(array $overrides = []): array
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

function manufacturingCashAddDecisions(
    CourseQuarter $quarter,
    Firm $firm,
    array $forecasting = [],
    array $production = [],
    array $pricing = [],
    array $sourcing = [],
    array $marketing = [],
    array $quality = [],
    array $logistics = [],
    array $notes = [],
): void {
    manufacturingCashDecision($quarter, $firm, 'forecasting', array_merge([
        'forecast_p1_r1' => 0,
        'forecast_p1_r2' => 0,
        'forecast_p1_r3' => 0,
        'forecast_p2_r1' => 0,
        'forecast_p2_r2' => 0,
        'forecast_p2_r3' => 0,
        'forecast_confidence' => 'medium',
    ], $forecasting));
    manufacturingCashDecision($quarter, $firm, 'pricing', array_merge([
        'price_p1_r1' => 500,
        'price_p1_r2' => 500,
        'price_p1_r3' => 500,
        'price_p2_r1' => 850,
        'price_p2_r2' => 850,
        'price_p2_r3' => 850,
        'discount_policy' => 'none',
    ], $pricing));
    manufacturingCashDecision($quarter, $firm, 'production', array_merge([
        'p1_production' => 0,
        'p2_production' => 0,
        'shifts' => 1,
        'postponed_flag' => 'NO',
        'postponed_pct' => 0,
    ], $production));
    manufacturingCashDecision($quarter, $firm, 'sourcing', array_merge([
        'primary_supplier' => 'SUP001',
        'primary_alloc' => 1.0,
        'secondary_supplier' => 'NONE',
    ], $sourcing));
    manufacturingCashDecision($quarter, $firm, 'marketing', array_merge([
        'marketing_budget_pct' => 0.05,
        'marketing_alloc_champions' => 0.50,
        'marketing_alloc_growth' => 0.30,
        'marketing_alloc_at_risk' => 0.15,
        'marketing_alloc_other' => 0.05,
    ], $marketing));
    manufacturingCashDecision($quarter, $firm, 'quality', array_merge(['inspection_level' => 'NONE'], $quality));
    manufacturingCashDecision($quarter, $firm, 'logistics', array_merge(['logistics_mode' => 'STANDARD'], $logistics));
    manufacturingCashDecision($quarter, $firm, 'notes_elections', manufacturingCashNotes($notes));
}

it('calculates operating cash flow fields and signed working-capital treatment', function () {
    $context = manufacturingCashSyntheticContext();
    $result = manufacturingCashInvokeWithContext('calculateCashFlowAndDebtDetails', $context);

    expect($result['cf_net_income'])->toBe(1000000.0)
        ->and($result['cf_depr'])->toBe(100000.0)
        ->and($result['cf_lifo'])->toBe(5000.0)
        ->and($result['cf_ar_chg'])->toBe(500000.0)
        ->and($result['cf_inv_chg'])->toBe(1000000.0)
        ->and($result['cf_ap_chg'])->toBe(300000.0)
        ->and($result['cf_accrued_chg'])->toBe(60000.0)
        ->and($result['cf_warranty_chg'])->toBe(10000.0)
        ->and($result['cf_excise_chg'])->toBe(30000.0)
        ->and($result['cf_prepaid_chg'])->toBe(0.0)
        ->and($result['cf_def_rev_chg'])->toBe(0.0)
        ->and($result['cf_rou'])->toBe(0.0)
        ->and($context['computed']['cf_operating_cash'])->toBe(2965000.0)
        ->and($result['bs_cash'])->toBe(51490000.0);
});

it('calculates investing and financing cash flow fields', function () {
    $context = manufacturingCashSyntheticContext();
    $result = manufacturingCashInvokeWithContext('calculateCashFlowAndDebtDetails', $context);

    expect($result['cf_capex_mfg'])->toBe(500000.0)
        ->and($result['cf_capex_tech'])->toBe(200000.0)
        ->and($result['cf_capex_dc'])->toBe(100000.0)
        ->and($result['cf_disposal'])->toBe(0.0)
        ->and($result['cf_borrow_repay'])->toBe(625000.0)
        ->and($result['cf_lease_pmt'])->toBe(50000.0)
        ->and($result['cf_equity'])->toBe(0.0)
        ->and($result['cf_beg_cash'])->toBe(50000000.0)
        ->and($result['cf_cash_interest'])->toBe(500000.0)
        ->and($result['cf_cash_tax'])->toBe(125000.0)
        ->and($context['computed']['cf_investing_cash'])->toBe(-800000.0)
        ->and($context['computed']['cf_financing_cash'])->toBe(-675000.0);
});

it('handles auto draw using a single pass and caps severe shortfalls at borrowing limit', function () {
    $profitable = manufacturingCashSyntheticContext();
    $lossMaking = manufacturingCashSyntheticContext([
        'net_income' => -50000000,
        'borrowing_limit' => 100000000,
    ]);
    $severe = manufacturingCashSyntheticContext([
        'net_income' => -200000000,
        'borrowing_limit' => 12500000,
    ]);

    $profitableResult = manufacturingCashInvokeWithContext('calculateCashFlowAndDebtDetails', $profitable);
    $lossResult = manufacturingCashInvokeWithContext('calculateCashFlowAndDebtDetails', $lossMaking);
    $severeResult = manufacturingCashInvokeWithContext('calculateCashFlowAndDebtDetails', $severe);

    expect($profitableResult['cf_borrow_proc'])->toBe(0.0)
        ->and($profitableResult['n5_auto_draw'])->toBe(0.0)
        ->and($lossResult['cf_borrow_proc'])->toBe(510000.0)
        ->and($lossResult['n5_auto_draw'])->toBe(510000.0)
        ->and($lossResult['bs_cash'])->toBe(1000000.0)
        ->and($lossResult['cf_cash_interest'])->toBe(500000.0)
        ->and($severeResult['cf_borrow_proc'])->toBe(12500000.0)
        ->and($severeResult['n5_auto_draw'])->toBe(12500000.0);
});

it('calculates Note 5 debt details and covenant ratios', function () {
    $context = manufacturingCashSyntheticContext();
    $result = manufacturingCashInvokeWithContext('calculateCashFlowAndDebtDetails', $context);

    expect($result['n5_balance'])->toBe(24375000.0)
        ->and($result['n5_mat_y1'])->toBe(2500000.0)
        ->and($result['n5_mat_y2'])->toBe(9000000.0)
        ->and($result['n5_mat_beyond'])->toBe(13500000.0)
        ->and($result['n5_int_recon'])->toBe(500000.0)
        ->and(abs($result['n5_cov_curr'] - (65990000 / 8860000)))->toBeLessThan(0.000001)
        ->and(abs($result['n5_cov_de'] - (24375000 / 87000000)))->toBeLessThan(0.000001)
        ->and($result['n5_cov_margin'])->toBe(0.5)
        ->and($result['n5_cov_interest'])->toBe(1.0)
        ->and($result['n5_cov_cash'])->toBe(51.49);
});

it('returns zero covenant ratios for zero denominators', function () {
    $context = manufacturingCashSyntheticContext([
        'net_revenue' => 0,
        'operating_income' => 0,
        'is_interest' => 0,
        'bs_ar' => 0,
        'bs_inventory' => 0,
        'bs_ap' => 0,
        'bs_warranty_res' => 0,
        'bs_sl_accrual' => 0,
        'bs_excise' => 0,
        'bs_curr_ltd' => 0,
        'bs_ltd' => 0,
        'bs_common' => 0,
        'bs_retained' => 0,
        'bs_curr_ni' => 0,
        'borrowing_limit' => 0,
    ], ['minimum_cash_buffer' => 0]);

    $result = manufacturingCashInvokeWithContext('calculateCashFlowAndDebtDetails', $context);

    expect($result['n5_cov_curr'])->toBe(0.0)
        ->and($result['n5_cov_de'])->toBe(0.0)
        ->and($result['n5_cov_margin'])->toBe(0.0)
        ->and($result['n5_cov_interest'])->toBe(0.0)
        ->and($result['n5_cov_cash'])->toBe(0.0);
});

it('can show positive operating cash despite negative net income through depreciation add-back', function () {
    $context = manufacturingCashSyntheticContext([
        'net_income' => -50000,
        'period_depr' => 200000,
        'n3_lifo_chg' => 0,
        'bs_ar' => 8000000,
        'bs_inventory' => 8000000,
        'bs_ap' => 6000000,
        'n6_war_close' => 0,
        'n6_sl_close' => 0,
        'n6_exc_close' => 0,
        'bs_warranty_res' => 0,
        'bs_sl_accrual' => 0,
        'bs_excise' => 0,
    ]);

    manufacturingCashInvokeWithContext('calculateCashFlowAndDebtDetails', $context);

    expect($context['computed']['cf_operating_cash'])->toBe(150000.0);
});

it('preserves prior phases and produces all 125 fields with intentional placeholders', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCashContext();
    $firm = $firms->first();

    manufacturingCashAddDecisions($quarter, $firm, ['forecast_p1_r1' => 10000], ['p1_production' => 10000], sourcing: [
        'primary_supplier' => 'SUP005',
    ]);

    $result = app(ManufacturingCFEngine::class)->calculate($quarter)[$firm->id];

    expect(array_keys($result))->toBe(ManufacturingCFEngine::FIELD_KEYS)
        ->and($result)->toHaveCount(125)
        ->and($result['is_p1_rev'])->toBe(5000000.0)
        ->and($result['is_raw_mat'])->toBe(1500000.0)
        ->and($result['is_marketing'])->toBe(250000.0)
        ->and($result['is_interest'])->toBeGreaterThan(0)
        ->and($result['n4_mfg_gross'])->toBe(20000000.0)
        ->and($result['cf_net_income'])->not->toBe(0.0)
        ->and($result['n5_balance'])->toBeGreaterThan(0);

    foreach ([
        'bs_rou', 'bs_wages', 'bs_mkt', 'bs_def_rev', 'bs_lease', 'bs_dtl',
        'n4_cwip', 'n4_disposal_nbv', 'n4_disposal_proc', 'n4_disposal_gain',
        'cf_rou', 'cf_prepaid_chg', 'cf_def_rev_chg', 'cf_equity', 'cf_disposal',
    ] as $placeholder) {
        expect($result[$placeholder])->toBe(0.0);
    }
});

it('calculates firms independently with different auto draw behavior', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCashContext(2);
    [$profitableFirm, $lossFirm] = $firms->all();

    manufacturingCashAddDecisions($quarter, $profitableFirm, ['forecast_p1_r1' => 100000], ['p1_production' => 100000], sourcing: [
        'primary_supplier' => 'SUP006',
    ], marketing: [
        'marketing_budget_pct' => 0,
    ], notes: [
        'warranty_rate' => 0,
    ]);
    manufacturingCashAddDecisions($quarter, $lossFirm, ['forecast_p1_r1' => 1000000], ['p1_production' => 1000000], pricing: [
        'price_p1_r1' => 1,
    ], sourcing: [
        'primary_supplier' => 'SUP002',
    ]);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$profitableFirm->id]['cf_borrow_proc'])->toBe(0.0)
        ->and($results[$lossFirm->id]['cf_borrow_proc'])->toBeGreaterThan(0)
        ->and($results[$profitableFirm->id]['bs_cash'])->toBeGreaterThan($results[$lossFirm->id]['bs_cash']);
});

it('persists full 125-field results idempotently', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCashContext();
    $firm = $firms->first();

    manufacturingCashAddDecisions($quarter, $firm, ['forecast_p1_r1' => 50000], ['p1_production' => 50000], sourcing: [
        'primary_supplier' => 'SUP006',
    ], marketing: [
        'marketing_budget_pct' => 0,
    ], notes: [
        'warranty_rate' => 0,
    ]);

    $engine = app(ManufacturingCFEngine::class);
    $engine->persistEngineResults($quarter, $engine->calculate($quarter));

    $stored = EngineResult::query()->where('firm_id', $firm->id)->firstOrFail();

    expect($stored->results)->toHaveCount(125)
        ->and(array_keys($stored->results))->toBe(ManufacturingCFEngine::FIELD_KEYS)
        ->and($stored->results['cf_net_income'])->not->toEqual(0.0)
        ->and($stored->results['n5_balance'])->toBeGreaterThan(0)
        ->and(EngineResult::query()->count())->toBe(1);

    FirmQuarterDecision::query()
        ->where('firm_id', $firm->id)
        ->where('category', 'production')
        ->firstOrFail()
        ->forceFill(['decisions' => [
            'p1_production' => 25000,
            'p2_production' => 0,
            'shifts' => 1,
            'postponed_flag' => 'NO',
            'postponed_pct' => 0,
        ]])
        ->save();

    $engine->persistEngineResults($quarter, $engine->calculate($quarter));

    expect(EngineResult::query()->count())->toBe(1)
        ->and(EngineResult::query()->where('firm_id', $firm->id)->firstOrFail()->results['is_raw_mat'])->toEqual(2750000.0);
});
