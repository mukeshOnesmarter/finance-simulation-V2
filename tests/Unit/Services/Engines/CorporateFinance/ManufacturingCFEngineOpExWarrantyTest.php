<?php

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\Scenario;
use App\Models\ScenarioParameter;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

function manufacturingOpExTask81Keys(): array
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

function manufacturingOpExTask82Keys(): array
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

function manufacturingOpExTask83Keys(): array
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

function manufacturingOpExTask84Keys(): array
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

function manufacturingOpExTask85Keys(): array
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

function manufacturingOpExTask86Keys(): array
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

function manufacturingOpExScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

function manufacturingOpExContext(int $firmCount = 1): array
{
    $course = Course::factory()->create([
        'scenario_id' => manufacturingOpExScenario()->id,
        'name' => 'Manufacturing OpEx Course',
    ]);
    $quarter = CourseQuarter::factory()->for($course)->quarterNumber(1)->create();
    $firms = Firm::factory()
        ->count($firmCount)
        ->sequence(...array_map(fn (int $number): array => ['firm_number' => $number], range(1, $firmCount)))
        ->for($course)
        ->create();

    return compact('course', 'quarter', 'firms');
}

function manufacturingOpExDecision(CourseQuarter $quarter, Firm $firm, string $category, array $decisions): void
{
    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => $category,
            'decisions' => $decisions,
        ]);
}

function manufacturingOpExForecasting(array $overrides = []): array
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

function manufacturingOpExPricing(array $overrides = []): array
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

function manufacturingOpExProduction(array $overrides = []): array
{
    return array_merge([
        'p1_production' => 0,
        'p2_production' => 0,
        'shifts' => 1,
        'postponed_flag' => 'NO',
        'postponed_pct' => 0,
    ], $overrides);
}

function manufacturingOpExSourcing(array $overrides = []): array
{
    return array_merge([
        'primary_supplier' => 'SUP001',
        'primary_alloc' => 1.0,
        'secondary_supplier' => 'NONE',
    ], $overrides);
}

function manufacturingOpExMarketing(array $overrides = []): array
{
    return array_merge([
        'marketing_budget_pct' => 0.05,
        'marketing_alloc_champions' => 0.50,
        'marketing_alloc_growth' => 0.30,
        'marketing_alloc_at_risk' => 0.15,
        'marketing_alloc_other' => 0.05,
    ], $overrides);
}

function manufacturingOpExNotes(array $overrides = []): array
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

function manufacturingOpExAddDecisions(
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
    manufacturingOpExDecision($quarter, $firm, 'forecasting', manufacturingOpExForecasting($forecasting));
    manufacturingOpExDecision($quarter, $firm, 'pricing', manufacturingOpExPricing($pricing));
    manufacturingOpExDecision($quarter, $firm, 'production', manufacturingOpExProduction($production));
    manufacturingOpExDecision($quarter, $firm, 'sourcing', manufacturingOpExSourcing($sourcing));
    manufacturingOpExDecision($quarter, $firm, 'marketing', manufacturingOpExMarketing($marketing));
    manufacturingOpExDecision($quarter, $firm, 'quality', array_merge(['inspection_level' => 'NONE'], $quality));
    manufacturingOpExDecision($quarter, $firm, 'logistics', array_merge(['logistics_mode' => 'STANDARD'], $logistics));
    manufacturingOpExDecision($quarter, $firm, 'notes_elections', manufacturingOpExNotes($notes));
}

function manufacturingOpExResult(CourseQuarter $quarter, Firm $firm): array
{
    return app(ManufacturingCFEngine::class)->calculate($quarter)[$firm->id];
}

function manufacturingOpExSetParameter(Scenario $scenario, string $key, int|float|string|bool $value): void
{
    ScenarioParameter::query()
        ->where('scenario_id', $scenario->id)
        ->where('parameter_key', $key)
        ->firstOrFail()
        ->forceFill(['parameter_value' => ['value' => $value]])
        ->save();
}

function manufacturingOpExContextAfterPhases(CourseQuarter $quarter, Firm $firm): array
{
    $engine = app(ManufacturingCFEngine::class);
    $load = new ReflectionMethod(ManufacturingCFEngine::class, 'loadFirmInputs');
    $demand = new ReflectionMethod(ManufacturingCFEngine::class, 'calculateDemandAndRevenue');
    $cogs = new ReflectionMethod(ManufacturingCFEngine::class, 'calculateCogsAndInventory');
    $opex = new ReflectionMethod(ManufacturingCFEngine::class, 'calculateOperatingExpensesAndWarranty');

    $load->setAccessible(true);
    $demand->setAccessible(true);
    $cogs->setAccessible(true);
    $opex->setAccessible(true);

    $context = [
        'inputs' => $load->invoke($engine, $quarter, $firm),
        'computed' => [],
    ];

    $args = [&$context];
    $demand->invokeArgs($engine, $args);
    $cogs->invokeArgs($engine, $args);
    $partial = $opex->invokeArgs($engine, $args);

    return [$context, $partial];
}

it('calculates marketing from gross revenue rather than net revenue', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext(2);
    [$budgetedFirm, $zeroBudgetFirm] = $firms->all();

    manufacturingOpExAddDecisions($quarter, $budgetedFirm, ['forecast_p1_r1' => 2000], ['p1_production' => 2000]);
    manufacturingOpExAddDecisions($quarter, $zeroBudgetFirm, ['forecast_p1_r1' => 2000], ['p1_production' => 2000], marketing: [
        'marketing_budget_pct' => 0,
    ]);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);
    $netRevenue = $results[$budgetedFirm->id]['is_p1_rev']
        - $results[$budgetedFirm->id]['is_returns']
        - $results[$budgetedFirm->id]['is_rebates'];

    expect($results[$budgetedFirm->id]['is_p1_rev'])->toBe(1000000.0)
        ->and($results[$budgetedFirm->id]['is_marketing'])->toBe(50000.0)
        ->and($results[$budgetedFirm->id]['is_marketing'])->not->toBe($netRevenue * 0.05)
        ->and($results[$zeroBudgetFirm->id]['is_marketing'])->toBe(0.0);
});

it('calculates freight by logistics mode and units sold', function (string $mode, float $expected): void {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();

    manufacturingOpExAddDecisions($quarter, $firm, ['forecast_p1_r1' => 1000], ['p1_production' => 1000], logistics: [
        'logistics_mode' => $mode,
    ]);

    expect(manufacturingOpExResult($quarter, $firm)['is_freight'])->toBe($expected);
})->with([
    'STANDARD' => ['STANDARD', 8000.0],
    'EXPRESS' => ['EXPRESS', 15000.0],
    'AIR' => ['AIR', 35000.0],
]);

it('calculates zero freight when no units are sold', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();

    manufacturingOpExAddDecisions($quarter, $firm, production: ['p1_production' => 1000], logistics: [
        'logistics_mode' => 'AIR',
    ]);

    expect(manufacturingOpExResult($quarter, $firm)['is_freight'])->toBe(0.0);
});

it('calculates service level penalties as magnitudes and preserves classification context', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext(3);
    [$standardFirm, $revenueReductionFirm, $expressFirm] = $firms->all();

    manufacturingOpExAddDecisions($quarter, $standardFirm, ['forecast_p1_r1' => 10000], ['p1_production' => 10000], notes: [
        'sl_class' => 'Operating Expense',
    ]);
    manufacturingOpExAddDecisions($quarter, $revenueReductionFirm, ['forecast_p1_r1' => 10000], ['p1_production' => 10000], notes: [
        'sl_class' => 'Revenue Reduction',
    ]);
    manufacturingOpExAddDecisions($quarter, $expressFirm, ['forecast_p1_r1' => 10000], ['p1_production' => 10000], logistics: [
        'logistics_mode' => 'EXPRESS',
    ]);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);
    [$context] = manufacturingOpExContextAfterPhases($quarter, $revenueReductionFirm);

    expect($results[$standardFirm->id]['is_sl_penalties'])->toBe(6000.0)
        ->and($results[$revenueReductionFirm->id]['is_sl_penalties'])->toBe(6000.0)
        ->and($results[$expressFirm->id]['is_sl_penalties'])->toBeFloat()
        ->and($results[$expressFirm->id]['is_sl_penalties'])->toEqualWithDelta(2500.0, 0.000001)
        ->and($context['computed']['sl_class'])->toBe('Revenue Reduction')
        ->and($context['computed']['sl_penalty_magnitude'])->toBe(6000.0);
});

it('calculates excise duty with and without postponed production savings', function (string $flag, float $pct, float $expected): void {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();

    manufacturingOpExAddDecisions(
        $quarter,
        $firm,
        ['forecast_p1_r2' => 2000, 'forecast_p1_r3' => 1000],
        ['p1_production' => 3000, 'postponed_flag' => $flag, 'postponed_pct' => $pct],
    );

    expect(manufacturingOpExResult($quarter, $firm)['is_excise'])->toBe($expected);
})->with([
    'not postponed' => ['NO', 0.0, 70000.0],
    'half postponed' => ['YES', 0.50, 49000.0],
    'fully postponed' => ['YES', 1.0, 28000.0],
]);

it('calculates zero excise when regional revenue is zero', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();

    manufacturingOpExAddDecisions($quarter, $firm, production: [
        'p1_production' => 3000,
        'postponed_flag' => 'YES',
        'postponed_pct' => 1.0,
    ]);

    expect(manufacturingOpExResult($quarter, $firm)['is_excise'])->toBe(0.0);
});

it('calculates inspection expense by inspection level', function (string $level, float $expected): void {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();

    manufacturingOpExAddDecisions($quarter, $firm, production: ['p1_production' => 10000], quality: [
        'inspection_level' => $level,
    ]);

    expect(manufacturingOpExResult($quarter, $firm)['is_inspection'])->toBe($expected);
})->with([
    'NONE' => ['NONE', 0.0],
    'BASIC' => ['BASIC', 20000.0],
    'FULL' => ['FULL', 50000.0],
]);

it('calculates administrative overhead and period depreciation', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext(3);
    [$straightLineFirm, $ddbFirm, $customLifeFirm] = $firms->all();

    manufacturingOpExAddDecisions($quarter, $straightLineFirm);
    manufacturingOpExAddDecisions($quarter, $ddbFirm, notes: ['depr_method' => 'Double Declining Balance']);
    manufacturingOpExAddDecisions($quarter, $customLifeFirm, notes: [
        'life_mfg' => 20,
        'life_tech' => 5,
        'life_dc' => 10,
    ]);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);
    [$context] = manufacturingOpExContextAfterPhases($quarter, $straightLineFirm);

    expect($results[$straightLineFirm->id]['is_admin'])->toBe(1437500.0)
        ->and($results[$ddbFirm->id]['is_admin'])->toBe(2375000.0)
        ->and($results[$customLifeFirm->id]['is_admin'])->toBe(1375000.0)
        ->and($context['computed']['depr_mfg'])->toBe(500000.0)
        ->and($context['computed']['depr_tech'])->toBe(250000.0)
        ->and($context['computed']['depr_dc'])->toBe(187500.0)
        ->and($context['computed']['period_depr'])->toBe(937500.0);
});

it('calculates warranty roll-forward from net revenue', function (float $rate, float $expectedExpense, float $expectedPaid, float $expectedClose): void {
    ['course' => $course, 'quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();
    manufacturingOpExSetParameter($course->scenario, 'rebate_rate', 0);
    manufacturingOpExSetParameter($course->scenario, 'returns_rate_on_defects', 0);

    manufacturingOpExAddDecisions($quarter, $firm, ['forecast_p1_r1' => 2000], ['p1_production' => 2000], notes: [
        'warranty_rate' => $rate,
    ]);

    $result = manufacturingOpExResult($quarter, $firm);

    expect($result['n6_war_open'])->toBe(0.0)
        ->and($result['n6_war_exp'])->toBe($expectedExpense)
        ->and($result['n6_war_paid'])->toBe($expectedPaid)
        ->and($result['n6_war_close'])->toBe($expectedClose)
        ->and($result['is_warranty'])->toBe($expectedExpense);
})->with([
    'one percent' => [0.01, 10000.0, 4000.0, 6000.0],
    'five percent' => [0.05, 50000.0, 20000.0, 30000.0],
]);

it('calculates zero warranty values for zero net revenue', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();

    manufacturingOpExAddDecisions($quarter, $firm, notes: ['warranty_rate' => 0.05]);

    $result = manufacturingOpExResult($quarter, $firm);

    expect($result['is_warranty'])->toBe(0.0)
        ->and($result['n6_war_exp'])->toBe(0.0)
        ->and($result['n6_war_paid'])->toBe(0.0)
        ->and($result['n6_war_close'])->toBe(0.0);
});

it('calculates service level and excise accrual roll-forwards', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext(2);
    [$slFirm, $exciseFirm] = $firms->all();

    manufacturingOpExAddDecisions($quarter, $slFirm, ['forecast_p1_r1' => 20000], ['p1_production' => 20000]);
    manufacturingOpExAddDecisions($quarter, $exciseFirm, ['forecast_p1_r2' => 2000, 'forecast_p1_r3' => 1000], ['p1_production' => 3000]);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$slFirm->id]['n6_sl_open'])->toBe(0.0)
        ->and($results[$slFirm->id]['n6_sl_exp'])->toBe(12000.0)
        ->and($results[$slFirm->id]['n6_sl_paid'])->toBe(6000.0)
        ->and($results[$slFirm->id]['n6_sl_close'])->toBe(6000.0)
        ->and($results[$exciseFirm->id]['n6_exc_open'])->toBe(0.0)
        ->and($results[$exciseFirm->id]['n6_exc_acc'])->toBe(70000.0)
        ->and($results[$exciseFirm->id]['n6_exc_paid'])->toBe(56000.0)
        ->and($results[$exciseFirm->id]['n6_exc_close'])->toBe(14000.0);
});

it('calculates zero service level roll-forward when penalty magnitude is zero', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();

    manufacturingOpExAddDecisions($quarter, $firm);

    $result = manufacturingOpExResult($quarter, $firm);

    expect($result['n6_sl_exp'])->toBe(0.0)
        ->and($result['n6_sl_paid'])->toBe(0.0)
        ->and($result['n6_sl_close'])->toBe(0.0);
});

it('calculates Note 6 commitments', function (string $procTerms, float $expectedPoFob): void {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();

    manufacturingOpExAddDecisions($quarter, $firm, production: ['p1_production' => 10000], sourcing: [
        'primary_supplier' => 'SUP005',
    ], notes: [
        'proc_terms' => $procTerms,
    ]);

    $result = manufacturingOpExResult($quarter, $firm);

    expect($result['n6_supplier'])->toBe(1500000.0)
        ->and($result['n6_po_fob'])->toBe($expectedPoFob)
        ->and($result['n6_lease'])->toBe(0.0);
})->with([
    'FOB Shipping Point' => ['FOB Shipping Point', 1.0],
    'FOB Destination' => ['FOB Destination', 0.0],
]);

it('handles combined accounting election scenarios', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext(2);
    [$lifoFirm, $fifoFirm] = $firms->all();

    manufacturingOpExAddDecisions($quarter, $lifoFirm, ['forecast_p1_r2' => 2000, 'forecast_p1_r3' => 1000], [
        'p1_production' => 3000,
        'postponed_flag' => 'YES',
        'postponed_pct' => 0.5,
    ], sourcing: ['primary_supplier' => 'SUP005'], notes: [
        'inv_method' => 'LIFO',
        'proc_terms' => 'FOB Shipping Point',
        'sl_class' => 'Operating Expense',
    ]);
    manufacturingOpExAddDecisions($quarter, $fifoFirm, ['forecast_p1_r2' => 2000, 'forecast_p1_r3' => 1000], [
        'p1_production' => 3000,
        'postponed_flag' => 'NO',
    ], sourcing: ['primary_supplier' => 'SUP005'], notes: [
        'inv_method' => 'FIFO',
        'proc_terms' => 'FOB Destination',
        'sl_class' => 'Revenue Reduction',
    ]);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$lifoFirm->id]['is_excise'])->toBe(49000.0)
        ->and($results[$lifoFirm->id]['n6_po_fob'])->toBe(1.0)
        ->and($results[$fifoFirm->id]['is_excise'])->toBe(70000.0)
        ->and($results[$fifoFirm->id]['n6_po_fob'])->toBe(0.0);
});

it('preserves Task 81 and Task 82 outputs while keeping unimplemented fields zero', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();

    manufacturingOpExAddDecisions($quarter, $firm, ['forecast_p1_r1' => 8000], ['p1_production' => 10000], sourcing: [
        'primary_supplier' => 'SUP005',
    ], notes: [
        'inv_method' => 'LIFO',
    ]);

    $result = manufacturingOpExResult($quarter, $firm);

    expect($result['is_p1_rev'])->toBe(4000000.0)
        ->and($result['is_raw_mat'])->toBe(1500000.0)
        ->and($result['is_lifo_adj'])->toBe(9000.0)
        ->and($result['is_marketing'])->toBe(200000.0);

    foreach (array_diff(ManufacturingCFEngine::FIELD_KEYS, [...manufacturingOpExTask81Keys(), ...manufacturingOpExTask82Keys(), ...manufacturingOpExTask83Keys(), ...manufacturingOpExTask84Keys(), ...manufacturingOpExTask85Keys(), ...manufacturingOpExTask86Keys()]) as $key) {
        expect($result[$key])->toBe(0.0);
    }

    expect($result['cf_equity'])->toBe(0.0)
        ->and($result['cf_disposal'])->toBe(0.0);
});

it('calculates multi-firm service level magnitude independently from classification', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext(2);
    [$operatingExpenseFirm, $revenueReductionFirm] = $firms->all();

    manufacturingOpExAddDecisions($quarter, $operatingExpenseFirm, ['forecast_p1_r1' => 10000], ['p1_production' => 10000], notes: [
        'sl_class' => 'Operating Expense',
    ]);
    manufacturingOpExAddDecisions($quarter, $revenueReductionFirm, ['forecast_p1_r1' => 10000], ['p1_production' => 10000], notes: [
        'sl_class' => 'Revenue Reduction',
    ]);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$operatingExpenseFirm->id]['is_sl_penalties'])->toBe(6000.0)
        ->and($results[$revenueReductionFirm->id]['is_sl_penalties'])->toBe(6000.0);
});

it('persists Task 81 Task 82 and Task 83 outputs idempotently', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingOpExContext();
    $firm = $firms->first();

    manufacturingOpExAddDecisions($quarter, $firm, ['forecast_p1_r1' => 10000], ['p1_production' => 10000], sourcing: [
        'primary_supplier' => 'SUP005',
    ]);

    $engine = app(ManufacturingCFEngine::class);
    $engine->persistEngineResults($quarter, $engine->calculate($quarter));

    $stored = EngineResult::query()->where('firm_id', $firm->id)->firstOrFail();

    expect($stored->results['is_p1_rev'])->toEqual(5000000.0)
        ->and($stored->results['is_raw_mat'])->toEqual(1500000.0)
        ->and($stored->results['is_marketing'])->toEqual(250000.0)
        ->and(EngineResult::query()->count())->toBe(1);

    FirmQuarterDecision::query()
        ->where('firm_id', $firm->id)
        ->where('category', 'marketing')
        ->firstOrFail()
        ->forceFill(['decisions' => manufacturingOpExMarketing(['marketing_budget_pct' => 0.10])])
        ->save();

    $engine->persistEngineResults($quarter, $engine->calculate($quarter));

    expect(EngineResult::query()->count())->toBe(1)
        ->and(EngineResult::query()->where('firm_id', $firm->id)->firstOrFail()->results['is_marketing'])->toEqual(500000.0);
});
