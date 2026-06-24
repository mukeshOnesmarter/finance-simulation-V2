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

function manufacturingBelowLineTask81Keys(): array
{
    return [
        'is_p1_rev',
        'is_p2_rev',
        'is_returns',
        'is_rebates',
        'n2_r1_p1',
        'n2_r1_p2',
        'n2_r2_p1',
        'n2_r2_p2',
        'n2_r3_p1',
        'n2_r3_p2',
        'n2_rebate_added',
    ];
}

function manufacturingBelowLineTask82Keys(): array
{
    return [
        'is_raw_mat',
        'is_labor',
        'is_overhead',
        'is_end_inv',
        'is_lifo_adj',
        'is_carry',
        'n3_raw_mat',
        'n3_wip',
        'n3_fg',
        'n3_in_transit',
        'n3_lifo_res',
        'n3_lifo_chg',
        'n3_overhead',
    ];
}

function manufacturingBelowLineTask83Keys(): array
{
    return [
        'is_marketing',
        'is_freight',
        'is_sl_penalties',
        'is_excise',
        'is_inspection',
        'is_admin',
        'is_warranty',
        'n6_supplier',
        'n6_po_fob',
        'n6_lease',
        'n6_war_open',
        'n6_war_exp',
        'n6_war_paid',
        'n6_war_close',
        'n6_sl_open',
        'n6_sl_exp',
        'n6_sl_paid',
        'n6_sl_close',
        'n6_exc_open',
        'n6_exc_acc',
        'n6_exc_paid',
        'n6_exc_close',
    ];
}

function manufacturingBelowLineTask84Keys(): array
{
    return [
        'is_interest',
        'is_other',
        'is_tax',
        'n5_rate',
        'n5_limit',
        'n5_draw_rate',
    ];
}

function manufacturingBelowLineTask85Keys(): array
{
    return [
        'bs_cash',
        'bs_ar',
        'bs_inventory',
        'bs_prepaid',
        'bs_ppe_gross',
        'bs_accum_depr',
        'bs_rou',
        'bs_tech_net',
        'bs_ap',
        'bs_wages',
        'bs_mkt',
        'bs_warranty_res',
        'bs_sl_accrual',
        'bs_excise',
        'bs_curr_ltd',
        'bs_def_rev',
        'bs_ltd',
        'bs_lease',
        'bs_dtl',
        'bs_common',
        'bs_retained',
        'bs_curr_ni',
        'n2_rebate_open',
        'n2_rebate_paid',
        'n4_mfg_gross',
        'n4_mfg_depr',
        'n4_mfg_net',
        'n4_tech_gross',
        'n4_tech_depr',
        'n4_tech_net',
        'n4_dc_gross',
        'n4_dc_depr',
        'n4_dc_net',
        'n4_cwip',
        'n4_disposal_nbv',
        'n4_disposal_proc',
        'n4_disposal_gain',
        'n4_util_rate',
    ];
}

function manufacturingBelowLineTask86Keys(): array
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

function manufacturingBelowLineScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

function manufacturingBelowLineParameters(): array
{
    return manufacturingBelowLineScenario()->parameters
        ->mapWithKeys(fn ($parameter): array => [
            $parameter->parameter_key => $parameter->parameter_value['value'] ?? null,
        ])
        ->all();
}

function manufacturingBelowLineContext(int $firmCount = 1): array
{
    $course = Course::factory()->create([
        'scenario_id' => manufacturingBelowLineScenario()->id,
        'name' => 'Manufacturing Below The Line Course',
    ]);
    $quarter = CourseQuarter::factory()->for($course)->quarterNumber(1)->create();
    $firms = Firm::factory()
        ->count($firmCount)
        ->sequence(...array_map(fn (int $number): array => ['firm_number' => $number], range(1, $firmCount)))
        ->for($course)
        ->create();

    return compact('course', 'quarter', 'firms');
}

function manufacturingBelowLineDecision(CourseQuarter $quarter, Firm $firm, string $category, array $decisions): void
{
    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => $category,
            'decisions' => $decisions,
        ]);
}

function manufacturingBelowLineForecasting(array $overrides = []): array
{
    return array_merge([
        'forecast_p1_r1' => 0,
        'forecast_p1_r2' => 0,
        'forecast_p1_r3' => 0,
        'forecast_p2_r1' => 0,
        'forecast_p2_r2' => 0,
        'forecast_p2_r3' => 0,
        'forecast_confidence' => 'medium',
    ], $overrides);
}

function manufacturingBelowLinePricing(array $overrides = []): array
{
    return array_merge([
        'price_p1_r1' => 500,
        'price_p1_r2' => 500,
        'price_p1_r3' => 500,
        'price_p2_r1' => 850,
        'price_p2_r2' => 850,
        'price_p2_r3' => 850,
        'discount_policy' => 'none',
    ], $overrides);
}

function manufacturingBelowLineProduction(array $overrides = []): array
{
    return array_merge([
        'p1_production' => 0,
        'p2_production' => 0,
        'shifts' => 1,
        'postponed_flag' => 'NO',
        'postponed_pct' => 0,
    ], $overrides);
}

function manufacturingBelowLineNotes(array $overrides = []): array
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

function manufacturingBelowLineAddDecisions(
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
    manufacturingBelowLineDecision($quarter, $firm, 'forecasting', manufacturingBelowLineForecasting($forecasting));
    manufacturingBelowLineDecision($quarter, $firm, 'pricing', manufacturingBelowLinePricing($pricing));
    manufacturingBelowLineDecision($quarter, $firm, 'production', manufacturingBelowLineProduction($production));
    manufacturingBelowLineDecision($quarter, $firm, 'sourcing', array_merge([
        'primary_supplier' => 'SUP001',
        'primary_alloc' => 1.0,
        'secondary_supplier' => 'NONE',
    ], $sourcing));
    manufacturingBelowLineDecision($quarter, $firm, 'marketing', array_merge([
        'marketing_budget_pct' => 0.05,
        'marketing_alloc_champions' => 0.50,
        'marketing_alloc_growth' => 0.30,
        'marketing_alloc_at_risk' => 0.15,
        'marketing_alloc_other' => 0.05,
    ], $marketing));
    manufacturingBelowLineDecision($quarter, $firm, 'quality', array_merge(['inspection_level' => 'NONE'], $quality));
    manufacturingBelowLineDecision($quarter, $firm, 'logistics', array_merge(['logistics_mode' => 'STANDARD'], $logistics));
    manufacturingBelowLineDecision($quarter, $firm, 'notes_elections', manufacturingBelowLineNotes($notes));
}

function manufacturingBelowLineResult(CourseQuarter $quarter, Firm $firm): array
{
    return app(ManufacturingCFEngine::class)->calculate($quarter)[$firm->id];
}

function manufacturingBelowLineSyntheticContext(array $computed): array
{
    return [
        'inputs' => [
            'decisions' => [],
            'parameters' => manufacturingBelowLineParameters(),
        ],
        'computed' => array_merge([
            'is_p1_rev' => 0,
            'is_p2_rev' => 0,
            'is_returns' => 0,
            'is_rebates' => 0,
            'net_revenue' => 0,
            'gross_profit' => 0,
            'total_cogs' => 0,
            'total_opex' => 0,
            'operating_income' => 0,
        ], $computed),
    ];
}

function manufacturingBelowLineInvoke(string $method, mixed ...$arguments): mixed
{
    $reflection = new ReflectionMethod(ManufacturingCFEngine::class, $method);
    $reflection->setAccessible(true);

    return $reflection->invoke(app(ManufacturingCFEngine::class), ...$arguments);
}

function manufacturingBelowLineInvokeWithContext(string $method, array &$context): mixed
{
    $reflection = new ReflectionMethod(ManufacturingCFEngine::class, $method);
    $reflection->setAccessible(true);

    $args = [&$context];

    return $reflection->invokeArgs(app(ManufacturingCFEngine::class), $args);
}

it('calculates credit scores and assigns excellent fair and distressed tiers', function () {
    $excellent = manufacturingBelowLineSyntheticContext([
        'net_revenue' => 1000000,
        'gross_profit' => 600000,
        'total_opex' => 100000,
        'operating_income' => 500000,
    ]);
    $fair = manufacturingBelowLineSyntheticContext([
        'net_revenue' => 1000000,
        'gross_profit' => 300000,
        'total_opex' => 100000,
        'operating_income' => 200000,
    ]);
    $distressed = manufacturingBelowLineSyntheticContext([
        'net_revenue' => 1000000,
        'gross_profit' => 100000,
        'total_opex' => 500000,
        'operating_income' => -100000,
    ]);

    $excellentResult = manufacturingBelowLineInvokeWithContext('calculateBelowTheLine', $excellent);
    $fairResult = manufacturingBelowLineInvokeWithContext('calculateBelowTheLine', $fair);
    $distressedResult = manufacturingBelowLineInvokeWithContext('calculateBelowTheLine', $distressed);

    expect($excellent['computed']['credit_tier'])->toBe('Excellent')
        ->and($excellentResult['n5_rate'])->toBe(0.08)
        ->and($fair['computed']['credit_tier'])->toBe('Fair')
        ->and($fairResult['n5_rate'])->toBe(0.18)
        ->and($distressed['computed']['credit_tier'])->toBe('Distressed')
        ->and($distressedResult['n5_rate'])->toBe(0.30);
});

it('handles zero revenue credit score calculation without division by zero', function () {
    $context = manufacturingBelowLineSyntheticContext([
        'net_revenue' => 0,
        'gross_profit' => 0,
        'total_opex' => 100,
        'operating_income' => 0,
    ]);

    manufacturingBelowLineInvokeWithContext('calculateBelowTheLine', $context);

    expect($context['computed']['credit_score'])->toBe(0.0)
        ->and($context['computed']['credit_tier'])->toBe('Distressed');
});

it('assigns credit tier boundaries exactly', function (float $score, string $tier, float $rate): void {
    $assigned = manufacturingBelowLineInvoke('assignCreditTier', $score, manufacturingBelowLineParameters());

    expect($assigned['tier'])->toBe($tier)
        ->and($assigned['rate'])->toBe($rate);
})->with([
    'exactly excellent' => [80.0, 'Excellent', 0.08],
    'just below excellent' => [79.99, 'Good', 0.12],
    'exactly good' => [60.0, 'Good', 0.12],
    'just below poor' => [19.99, 'Distressed', 0.30],
    'zero' => [0.0, 'Distressed', 0.30],
]);

it('calculates quarterly interest expense by credit tier', function (array $computed, float $expectedInterest, float $expectedRate): void {
    $context = manufacturingBelowLineSyntheticContext($computed);
    $result = manufacturingBelowLineInvokeWithContext('calculateBelowTheLine', $context);

    expect($result['is_interest'])->toBe($expectedInterest)
        ->and($result['n5_rate'])->toBe($expectedRate)
        ->and($result['n5_draw_rate'])->toBe($expectedRate)
        ->and($context['computed']['interest_rate'])->toBe($expectedRate)
        ->and($context['computed']['draw_rate'])->toBe($expectedRate);
})->with([
    'excellent' => [[
        'net_revenue' => 1000000,
        'gross_profit' => 600000,
        'total_opex' => 100000,
        'operating_income' => 500000,
    ], 500000.0, 0.08],
    'good' => [[
        'net_revenue' => 1000000,
        'gross_profit' => 400000,
        'total_opex' => 200000,
        'operating_income' => 300000,
    ], 750000.0, 0.12],
    'fair' => [[
        'net_revenue' => 1000000,
        'gross_profit' => 300000,
        'total_opex' => 100000,
        'operating_income' => 200000,
    ], 1125000.0, 0.18],
    'poor' => [[
        'net_revenue' => 1000000,
        'gross_profit' => 100000,
        'total_opex' => 300000,
        'operating_income' => 100000,
    ], 1500000.0, 0.24],
    'distressed' => [[
        'net_revenue' => 1000000,
        'gross_profit' => 100000,
        'total_opex' => 500000,
        'operating_income' => -100000,
    ], 1875000.0, 0.30],
]);

it('calculates tax only on positive taxable income', function () {
    $positive = manufacturingBelowLineSyntheticContext([
        'net_revenue' => 10000000,
        'gross_profit' => 6000000,
        'total_opex' => 1000000,
        'operating_income' => 5000000,
    ]);
    $negative = manufacturingBelowLineSyntheticContext([
        'net_revenue' => 1000000,
        'gross_profit' => 100000,
        'total_opex' => 500000,
        'operating_income' => -100000,
    ]);
    $zero = manufacturingBelowLineSyntheticContext([
        'net_revenue' => 0,
        'gross_profit' => 0,
        'total_opex' => 0,
        'operating_income' => 0,
    ]);

    $positiveResult = manufacturingBelowLineInvokeWithContext('calculateBelowTheLine', $positive);
    $negativeResult = manufacturingBelowLineInvokeWithContext('calculateBelowTheLine', $negative);
    $zeroResult = manufacturingBelowLineInvokeWithContext('calculateBelowTheLine', $zero);

    expect($positiveResult['is_tax'])->toBe(1125000.0)
        ->and($positive['computed']['taxable_income'])->toBe(4500000.0)
        ->and($positive['computed']['net_income'])->toBe(3375000.0)
        ->and($negativeResult['is_tax'])->toBe(0.0)
        ->and($zeroResult['is_tax'])->toBe(0.0);
});

it('sets Note 5 rate limit and draw rate from the assigned tier', function () {
    $context = manufacturingBelowLineSyntheticContext([
        'net_revenue' => 1000000,
        'gross_profit' => 400000,
        'total_opex' => 200000,
        'operating_income' => 300000,
    ]);

    $result = manufacturingBelowLineInvokeWithContext('calculateBelowTheLine', $context);

    expect($result['n5_rate'])->toBe(0.12)
        ->and($result['n5_limit'])->toBe(75000000.0)
        ->and($result['n5_draw_rate'])->toBe($result['n5_rate'])
        ->and($context['computed']['borrowing_limit'])->toBe(75000000.0);
});

it('adds below the line context values', function () {
    $context = manufacturingBelowLineSyntheticContext([
        'net_revenue' => 1000000,
        'gross_profit' => 600000,
        'total_opex' => 100000,
        'operating_income' => 500000,
    ]);

    manufacturingBelowLineInvokeWithContext('calculateBelowTheLine', $context);

    expect($context['computed'])->toHaveKeys([
        'credit_score',
        'credit_tier',
        'interest_rate',
        'borrowing_limit',
        'draw_rate',
        'is_interest',
        'taxable_income',
        'is_tax',
        'net_income',
    ]);
});

it('preserves prior phase outputs while keeping unimplemented fields zero', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingBelowLineContext();
    $firm = $firms->first();

    manufacturingBelowLineAddDecisions($quarter, $firm, ['forecast_p1_r1' => 10000], ['p1_production' => 10000], sourcing: [
        'primary_supplier' => 'SUP005',
    ]);

    $result = manufacturingBelowLineResult($quarter, $firm);

    expect($result['is_p1_rev'])->toBe(5000000.0)
        ->and($result['is_raw_mat'])->toBe(1500000.0)
        ->and($result['is_marketing'])->toBe(250000.0)
        ->and($result['is_interest'])->toBeGreaterThan(0)
        ->and($result['n5_rate'])->toBeGreaterThan(0);

    foreach (array_diff(ManufacturingCFEngine::FIELD_KEYS, [...manufacturingBelowLineTask81Keys(), ...manufacturingBelowLineTask82Keys(), ...manufacturingBelowLineTask83Keys(), ...manufacturingBelowLineTask84Keys(), ...manufacturingBelowLineTask85Keys(), ...manufacturingBelowLineTask86Keys()]) as $key) {
        expect($result[$key])->toBe(0.0);
    }

    expect($result['cf_equity'])->toBe(0.0)
        ->and($result['cf_disposal'])->toBe(0.0);
});

it('calculates different tiers interest and tax for different profitability profiles', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingBelowLineContext(2);
    [$profitableFirm, $lossFirm] = $firms->all();

    manufacturingBelowLineAddDecisions($quarter, $profitableFirm, ['forecast_p1_r1' => 100000], ['p1_production' => 100000], sourcing: [
        'primary_supplier' => 'SUP006',
    ], marketing: [
        'marketing_budget_pct' => 0,
    ], logistics: [
        'logistics_mode' => 'STANDARD',
    ], notes: [
        'warranty_rate' => 0,
    ]);
    manufacturingBelowLineAddDecisions($quarter, $lossFirm, production: ['p1_production' => 10000], sourcing: [
        'primary_supplier' => 'SUP002',
    ]);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$profitableFirm->id]['n5_rate'])->toBeLessThan($results[$lossFirm->id]['n5_rate'])
        ->and($results[$profitableFirm->id]['is_interest'])->toBeLessThan($results[$lossFirm->id]['is_interest'])
        ->and($results[$profitableFirm->id]['is_tax'])->toBeGreaterThan(0)
        ->and($results[$lossFirm->id]['is_tax'])->toBe(0.0);
});

it('persists Task 81 through Task 84 fields idempotently', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingBelowLineContext();
    $firm = $firms->first();

    manufacturingBelowLineAddDecisions($quarter, $firm, ['forecast_p1_r1' => 50000], ['p1_production' => 50000], sourcing: [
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
        ->and($stored->results['n5_rate'])->toBeGreaterThan(0)
        ->and(EngineResult::query()->count())->toBe(1);

    FirmQuarterDecision::query()
        ->where('firm_id', $firm->id)
        ->where('category', 'production')
        ->firstOrFail()
        ->forceFill(['decisions' => manufacturingBelowLineProduction(['p1_production' => 25000])])
        ->save();

    $engine->persistEngineResults($quarter, $engine->calculate($quarter));

    expect(EngineResult::query()->count())->toBe(1)
        ->and(EngineResult::query()->where('firm_id', $firm->id)->firstOrFail()->results['is_raw_mat'])->toEqual(2750000.0);
});
