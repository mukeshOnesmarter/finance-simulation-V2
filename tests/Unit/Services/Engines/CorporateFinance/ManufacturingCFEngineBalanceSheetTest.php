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

function manufacturingBalanceTask81Keys(): array
{
    return [
        'is_p1_rev', 'is_p2_rev', 'is_returns', 'is_rebates',
        'n2_r1_p1', 'n2_r1_p2', 'n2_r2_p1', 'n2_r2_p2', 'n2_r3_p1', 'n2_r3_p2',
        'n2_rebate_added',
    ];
}

function manufacturingBalanceTask82Keys(): array
{
    return [
        'is_raw_mat', 'is_labor', 'is_overhead', 'is_end_inv', 'is_lifo_adj', 'is_carry',
        'n3_raw_mat', 'n3_wip', 'n3_fg', 'n3_in_transit', 'n3_lifo_res', 'n3_lifo_chg',
        'n3_overhead',
    ];
}

function manufacturingBalanceTask83Keys(): array
{
    return [
        'is_marketing', 'is_freight', 'is_sl_penalties', 'is_excise', 'is_inspection',
        'is_admin', 'is_warranty', 'n6_supplier', 'n6_po_fob', 'n6_lease', 'n6_war_open',
        'n6_war_exp', 'n6_war_paid', 'n6_war_close', 'n6_sl_open', 'n6_sl_exp',
        'n6_sl_paid', 'n6_sl_close', 'n6_exc_open', 'n6_exc_acc', 'n6_exc_paid',
        'n6_exc_close',
    ];
}

function manufacturingBalanceTask84Keys(): array
{
    return ['is_interest', 'is_other', 'is_tax', 'n5_rate', 'n5_limit', 'n5_draw_rate'];
}

function manufacturingBalanceTask85Keys(): array
{
    return [
        'bs_cash', 'bs_ar', 'bs_inventory', 'bs_prepaid', 'bs_ppe_gross',
        'bs_accum_depr', 'bs_rou', 'bs_tech_net', 'bs_ap', 'bs_wages', 'bs_mkt',
        'bs_warranty_res', 'bs_sl_accrual', 'bs_excise', 'bs_curr_ltd', 'bs_def_rev',
        'bs_ltd', 'bs_lease', 'bs_dtl', 'bs_common', 'bs_retained', 'bs_curr_ni',
        'n2_rebate_open', 'n2_rebate_paid', 'n4_mfg_gross', 'n4_mfg_depr',
        'n4_mfg_net', 'n4_tech_gross', 'n4_tech_depr', 'n4_tech_net', 'n4_dc_gross',
        'n4_dc_depr', 'n4_dc_net', 'n4_cwip', 'n4_disposal_nbv', 'n4_disposal_proc',
        'n4_disposal_gain', 'n4_util_rate',
    ];
}

function manufacturingBalanceTask86Keys(): array
{
    return [
        'cf_net_income', 'cf_depr', 'cf_rou', 'cf_lifo', 'cf_ar_chg',
        'cf_inv_chg', 'cf_prepaid_chg', 'cf_ap_chg', 'cf_accrued_chg',
        'cf_warranty_chg', 'cf_def_rev_chg', 'cf_excise_chg', 'cf_capex_mfg',
        'cf_capex_tech', 'cf_capex_dc', 'cf_disposal', 'cf_borrow_proc',
        'cf_borrow_repay', 'cf_lease_pmt', 'cf_equity', 'cf_beg_cash',
        'cf_cash_interest', 'cf_cash_tax',
        'n5_balance', 'n5_auto_draw', 'n5_mat_y1', 'n5_mat_y2', 'n5_mat_beyond',
        'n5_cov_curr', 'n5_cov_de', 'n5_cov_margin', 'n5_cov_interest',
        'n5_cov_cash', 'n5_int_recon',
    ];
}

function manufacturingBalanceScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

function manufacturingBalanceParameters(array $overrides = []): array
{
    return array_merge(
        manufacturingBalanceScenario()->parameters
            ->mapWithKeys(fn ($parameter): array => [
                $parameter->parameter_key => $parameter->parameter_value['value'] ?? null,
            ])
            ->all(),
        $overrides,
    );
}

function manufacturingBalanceSyntheticContext(array $computed = [], array $production = [], array $parameterOverrides = []): array
{
    return [
        'inputs' => [
            'decisions' => [
                'production' => array_merge(['shifts' => 1], $production),
            ],
            'parameters' => manufacturingBalanceParameters($parameterOverrides),
        ],
        'computed' => array_merge([
            'net_revenue' => 0,
            'gross_revenue' => 0,
            'total_cogs' => 0,
            'total_opex' => 0,
            'operating_income' => 0,
            'depr_mfg' => 500000,
            'depr_tech' => 250000,
            'depr_dc' => 187500,
            'period_depr' => 937500,
            'n2_rebate_added' => 0,
            'is_interest' => 0,
            'is_tax' => 0,
            'net_income' => 0,
            'total_production' => 0,
            'blended_cost' => 0,
            'ending_inventory' => 0,
            'capitalized_carrying' => 0,
            'n6_war_close' => 0,
            'n6_sl_close' => 0,
            'n6_exc_close' => 0,
        ], $computed),
    ];
}

function manufacturingBalanceInvokeWithContext(string $method, array &$context): mixed
{
    $reflection = new ReflectionMethod(ManufacturingCFEngine::class, $method);
    $reflection->setAccessible(true);

    $args = [&$context];

    return $reflection->invokeArgs(app(ManufacturingCFEngine::class), $args);
}

function manufacturingBalanceContext(int $firmCount = 1): array
{
    $course = Course::factory()->create([
        'scenario_id' => manufacturingBalanceScenario()->id,
        'name' => 'Manufacturing Balance Sheet Course',
    ]);
    $quarter = CourseQuarter::factory()->for($course)->quarterNumber(1)->create();
    $firms = Firm::factory()
        ->count($firmCount)
        ->sequence(...array_map(fn (int $number): array => ['firm_number' => $number], range(1, $firmCount)))
        ->for($course)
        ->create();

    return compact('course', 'quarter', 'firms');
}

function manufacturingBalanceDecision(CourseQuarter $quarter, Firm $firm, string $category, array $decisions): void
{
    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => $category,
            'decisions' => $decisions,
        ]);
}

function manufacturingBalanceNotes(array $overrides = []): array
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

function manufacturingBalanceAddDecisions(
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
    manufacturingBalanceDecision($quarter, $firm, 'forecasting', array_merge([
        'forecast_p1_r1' => 0,
        'forecast_p1_r2' => 0,
        'forecast_p1_r3' => 0,
        'forecast_p2_r1' => 0,
        'forecast_p2_r2' => 0,
        'forecast_p2_r3' => 0,
        'forecast_confidence' => 'medium',
    ], $forecasting));
    manufacturingBalanceDecision($quarter, $firm, 'pricing', array_merge([
        'price_p1_r1' => 500,
        'price_p1_r2' => 500,
        'price_p1_r3' => 500,
        'price_p2_r1' => 850,
        'price_p2_r2' => 850,
        'price_p2_r3' => 850,
        'discount_policy' => 'none',
    ], $pricing));
    manufacturingBalanceDecision($quarter, $firm, 'production', array_merge([
        'p1_production' => 0,
        'p2_production' => 0,
        'shifts' => 1,
        'postponed_flag' => 'NO',
        'postponed_pct' => 0,
    ], $production));
    manufacturingBalanceDecision($quarter, $firm, 'sourcing', array_merge([
        'primary_supplier' => 'SUP001',
        'primary_alloc' => 1.0,
        'secondary_supplier' => 'NONE',
    ], $sourcing));
    manufacturingBalanceDecision($quarter, $firm, 'marketing', array_merge([
        'marketing_budget_pct' => 0.05,
        'marketing_alloc_champions' => 0.50,
        'marketing_alloc_growth' => 0.30,
        'marketing_alloc_at_risk' => 0.15,
        'marketing_alloc_other' => 0.05,
    ], $marketing));
    manufacturingBalanceDecision($quarter, $firm, 'quality', array_merge(['inspection_level' => 'NONE'], $quality));
    manufacturingBalanceDecision($quarter, $firm, 'logistics', array_merge(['logistics_mode' => 'STANDARD'], $logistics));
    manufacturingBalanceDecision($quarter, $firm, 'notes_elections', manufacturingBalanceNotes($notes));
}

function manufacturingBalanceResult(CourseQuarter $quarter, Firm $firm): array
{
    return app(ManufacturingCFEngine::class)->calculate($quarter)[$firm->id];
}

it('calculates cash from starting cash plus net income and depreciation', function () {
    $profit = manufacturingBalanceSyntheticContext([
        'net_income' => 1000000,
        'period_depr' => 937500,
    ]);
    $loss = manufacturingBalanceSyntheticContext([
        'net_income' => -2000000,
        'period_depr' => 937500,
    ]);

    $profitResult = manufacturingBalanceInvokeWithContext('calculateBalanceSheetAndPpe', $profit);
    $lossResult = manufacturingBalanceInvokeWithContext('calculateBalanceSheetAndPpe', $loss);

    expect($profitResult['bs_cash'])->toBe(51937500.0)
        ->and($lossResult['bs_cash'])->toBe(48937500.0)
        ->and($profit['computed']['starting_cash'])->toBe(50000000.0);
});

it('calculates accounts receivable inventory and carrying capitalization', function () {
    $periodCost = manufacturingBalanceSyntheticContext([
        'net_revenue' => 1000000,
        'ending_inventory' => 100000,
        'capitalized_carrying' => 0,
    ]);
    $productCost = manufacturingBalanceSyntheticContext([
        'net_revenue' => 1000000,
        'ending_inventory' => 100000,
        'capitalized_carrying' => 5000,
    ]);

    $periodResult = manufacturingBalanceInvokeWithContext('calculateBalanceSheetAndPpe', $periodCost);
    $productResult = manufacturingBalanceInvokeWithContext('calculateBalanceSheetAndPpe', $productCost);

    expect($periodResult['bs_ar'])->toBe(8200000.0)
        ->and($periodResult['bs_inventory'])->toBe(100000.0)
        ->and($productResult['bs_inventory'])->toBe(105000.0)
        ->and($productCost['computed']['inventory_change'])->toBe(5000.0);
});

it('calculates PP&E gross accumulated depreciation net assets and technology net', function () {
    $context = manufacturingBalanceSyntheticContext();
    $result = manufacturingBalanceInvokeWithContext('calculateBalanceSheetAndPpe', $context);

    expect($result['bs_ppe_gross'])->toBe(40000000.0)
        ->and($result['n4_mfg_gross'])->toBe(20000000.0)
        ->and($result['n4_mfg_depr'])->toBe(6500000.0)
        ->and($result['n4_mfg_net'])->toBe(13500000.0)
        ->and($result['n4_tech_gross'])->toBe(5000000.0)
        ->and($result['n4_tech_depr'])->toBe(1750000.0)
        ->and($result['n4_tech_net'])->toBe(3250000.0)
        ->and($result['n4_dc_gross'])->toBe(15000000.0)
        ->and($result['n4_dc_depr'])->toBe(4687500.0)
        ->and($result['n4_dc_net'])->toBe(10312500.0)
        ->and($result['bs_accum_depr'])->toBe(12937500.0)
        ->and($result['bs_tech_net'])->toBe($result['n4_tech_net'])
        ->and($result['n4_cwip'])->toBe(0.0)
        ->and($result['n4_disposal_nbv'])->toBe(0.0)
        ->and($result['n4_disposal_proc'])->toBe(0.0)
        ->and($result['n4_disposal_gain'])->toBe(0.0);
});

it('calculates utilization rate from shifts capacity and production', function (float $production, int $shifts, float $expected): void {
    $context = manufacturingBalanceSyntheticContext(['total_production' => $production], ['shifts' => $shifts]);
    $result = manufacturingBalanceInvokeWithContext('calculateBalanceSheetAndPpe', $context);

    expect($result['n4_util_rate'])->toBe($expected);
})->with([
    'one shift forty percent' => [100000.0, 1, 0.40],
    'three shifts eighty percent' => [600000.0, 3, 0.80],
    'zero production' => [0.0, 1, 0.0],
]);

it('calculates AP accrual balances debt equity and Note 2 rebate closing', function () {
    $context = manufacturingBalanceSyntheticContext([
        'net_income' => 1000000,
        'total_production' => 10000,
        'blended_cost' => 150,
        'n6_war_close' => 6000,
        'n6_sl_close' => 5000,
        'n6_exc_close' => 14000,
        'n2_rebate_added' => 20000,
    ]);
    $result = manufacturingBalanceInvokeWithContext('calculateBalanceSheetAndPpe', $context);

    expect($result['bs_ap'])->toBe(6450000.0)
        ->and($context['computed']['ap_change'])->toBe(450000.0)
        ->and($result['bs_warranty_res'])->toBe(6000.0)
        ->and($result['bs_sl_accrual'])->toBe(5000.0)
        ->and($result['bs_excise'])->toBe(14000.0)
        ->and($result['bs_curr_ltd'])->toBe(2500000.0)
        ->and($result['bs_ltd'])->toBe(22500000.0)
        ->and($context['computed']['total_debt'])->toBe(25000000.0)
        ->and($result['bs_common'])->toBe(50000000.0)
        ->and($result['bs_retained'])->toBe(36000000.0)
        ->and($result['bs_curr_ni'])->toBe(1000000.0)
        ->and($result['n2_rebate_open'])->toBe(0.0)
        ->and($result['n2_rebate_paid'])->toBe(14000.0);
});

it('backfills carrying accrual and debt context from prior phases', function () {
    $cogs = manufacturingBalanceSyntheticContext([
        'p1_unsold' => 1000,
        'p2_unsold' => 0,
        'is_p1_rev' => 0,
        'is_p2_rev' => 0,
        'is_returns' => 0,
        'is_rebates' => 0,
    ]);
    $cogs['inputs']['decisions'] = array_merge($cogs['inputs']['decisions'], [
        'production' => [
            'p1_production' => 1000,
            'p2_production' => 0,
            'shifts' => 1,
            'postponed_flag' => 'NO',
            'postponed_pct' => 0,
        ],
        'sourcing' => [
            'primary_supplier' => 'SUP005',
            'primary_alloc' => 1.0,
            'secondary_supplier' => 'NONE',
        ],
        'notes_elections' => manufacturingBalanceNotes(['carry_cost_treat' => 'Product Cost (Capitalize)']),
    ]);
    manufacturingBalanceInvokeWithContext('calculateCogsAndInventory', $cogs);

    $opex = manufacturingBalanceSyntheticContext([
        'is_p1_rev' => 1000000,
        'is_p2_rev' => 0,
        'is_returns' => 0,
        'is_rebates' => 20000,
        'n2_r2_p1' => 100000,
        'n2_r2_p2' => 0,
        'n2_r3_p1' => 100000,
        'n2_r3_p2' => 0,
        'total_units_sold' => 10000,
        'total_production' => 10000,
        'blended_cost' => 150,
        'gross_profit' => 500000,
    ]);
    $opex['inputs']['decisions'] = array_merge($opex['inputs']['decisions'], [
        'production' => ['postponed_flag' => 'NO', 'postponed_pct' => 0],
        'quality' => ['inspection_level' => 'NONE'],
        'logistics' => ['logistics_mode' => 'STANDARD'],
        'marketing' => ['marketing_budget_pct' => 0],
        'notes_elections' => manufacturingBalanceNotes(),
    ]);
    manufacturingBalanceInvokeWithContext('calculateOperatingExpensesAndWarranty', $opex);

    $belowLine = manufacturingBalanceSyntheticContext([
        'net_revenue' => 10000000,
        'gross_profit' => 6000000,
        'total_opex' => 1000000,
        'operating_income' => 5000000,
    ]);
    $belowResult = manufacturingBalanceInvokeWithContext('calculateBelowTheLine', $belowLine);

    expect($cogs['computed']['ending_inventory'])->toBeGreaterThan(0)
        ->and($cogs['computed']['capitalized_carrying'])->toBeGreaterThan(0)
        ->and($opex['computed'])->toHaveKeys(['n6_war_close', 'n6_sl_close', 'n6_exc_close'])
        ->and($belowResult['is_interest'])->toBe(500000.0);
});

it('preserves prior phases while leaving cash flow and unimplemented Note 5 fields zero', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingBalanceContext();
    $firm = $firms->first();

    manufacturingBalanceAddDecisions($quarter, $firm, ['forecast_p1_r1' => 10000], ['p1_production' => 10000], sourcing: [
        'primary_supplier' => 'SUP005',
    ]);

    $result = manufacturingBalanceResult($quarter, $firm);

    expect($result['is_p1_rev'])->toBe(5000000.0)
        ->and($result['is_raw_mat'])->toBe(1500000.0)
        ->and($result['is_marketing'])->toBe(250000.0)
        ->and($result['is_interest'])->toBeGreaterThan(0)
        ->and($result['bs_cash'])->not->toBe(0.0)
        ->and($result['n4_mfg_gross'])->toBe(20000000.0);

    foreach (array_diff(ManufacturingCFEngine::FIELD_KEYS, [...manufacturingBalanceTask81Keys(), ...manufacturingBalanceTask82Keys(), ...manufacturingBalanceTask83Keys(), ...manufacturingBalanceTask84Keys(), ...manufacturingBalanceTask85Keys(), ...manufacturingBalanceTask86Keys()]) as $key) {
        expect($result[$key])->toBe(0.0);
    }

    expect($result['cf_equity'])->toBe(0.0)
        ->and($result['cf_disposal'])->toBe(0.0);
});

it('calculates different retained earnings and cash for different firms', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingBalanceContext(2);
    [$profitableFirm, $lossFirm] = $firms->all();

    manufacturingBalanceAddDecisions($quarter, $profitableFirm, ['forecast_p1_r1' => 100000], ['p1_production' => 100000], sourcing: [
        'primary_supplier' => 'SUP006',
    ], marketing: [
        'marketing_budget_pct' => 0,
    ], notes: [
        'warranty_rate' => 0,
    ]);
    manufacturingBalanceAddDecisions($quarter, $lossFirm, production: ['p1_production' => 10000], sourcing: [
        'primary_supplier' => 'SUP002',
    ]);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$profitableFirm->id]['bs_retained'])->toBeGreaterThan($results[$lossFirm->id]['bs_retained'])
        ->and($results[$profitableFirm->id]['bs_cash'])->toBeGreaterThan($results[$lossFirm->id]['bs_cash']);
});

it('persists Task 81 through Task 85 fields idempotently', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingBalanceContext();
    $firm = $firms->first();

    manufacturingBalanceAddDecisions($quarter, $firm, ['forecast_p1_r1' => 50000], ['p1_production' => 50000], sourcing: [
        'primary_supplier' => 'SUP006',
    ], marketing: [
        'marketing_budget_pct' => 0,
    ], notes: [
        'warranty_rate' => 0,
    ]);

    $engine = app(ManufacturingCFEngine::class);
    $engine->persistEngineResults($quarter, $engine->calculate($quarter));

    $stored = EngineResult::query()->where('firm_id', $firm->id)->firstOrFail();

    expect($stored->results['is_p1_rev'])->toEqual(25000000.0)
        ->and($stored->results['is_raw_mat'])->toEqual(5500000.0)
        ->and($stored->results['is_admin'])->toEqual(1437500.0)
        ->and($stored->results['is_interest'])->toBeGreaterThan(0)
        ->and($stored->results['bs_cash'])->not->toEqual(0.0)
        ->and($stored->results['n4_util_rate'])->toEqual(0.20)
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
