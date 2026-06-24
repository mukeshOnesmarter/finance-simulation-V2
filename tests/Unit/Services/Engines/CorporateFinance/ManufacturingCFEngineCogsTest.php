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

function manufacturingCogsTask81Keys(): array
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

function manufacturingCogsTask82Keys(): array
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

function manufacturingCogsTask83Keys(): array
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

function manufacturingCogsTask84Keys(): array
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

function manufacturingCogsTask85Keys(): array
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

function manufacturingCogsTask86Keys(): array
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

function manufacturingCogsScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

function manufacturingCogsContext(int $firmCount = 1): array
{
    $course = Course::factory()->create([
        'scenario_id' => manufacturingCogsScenario()->id,
        'name' => 'Manufacturing COGS Course',
    ]);
    $quarter = CourseQuarter::factory()->for($course)->quarterNumber(1)->create();
    $firms = Firm::factory()
        ->count($firmCount)
        ->sequence(...array_map(fn (int $number): array => ['firm_number' => $number], range(1, $firmCount)))
        ->for($course)
        ->create();

    return compact('course', 'quarter', 'firms');
}

function manufacturingCogsDecision(CourseQuarter $quarter, Firm $firm, string $category, array $decisions): void
{
    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => $category,
            'decisions' => $decisions,
        ]);
}

function manufacturingCogsForecasting(float|int $p1 = 0, float|int $p2 = 0): array
{
    return [
        'forecast_p1_r1' => $p1,
        'forecast_p1_r2' => 0,
        'forecast_p1_r3' => 0,
        'forecast_p2_r1' => $p2,
        'forecast_p2_r2' => 0,
        'forecast_p2_r3' => 0,
        'forecast_confidence' => 'medium',
    ];
}

function manufacturingCogsPricing(float|int $p1 = 500, float|int $p2 = 850): array
{
    return [
        'price_p1_r1' => $p1,
        'price_p1_r2' => 500,
        'price_p1_r3' => 500,
        'price_p2_r1' => $p2,
        'price_p2_r2' => 850,
        'price_p2_r3' => 850,
        'discount_policy' => 'none',
    ];
}

function manufacturingCogsProduction(float|int $p1, float|int $p2 = 0, array $overrides = []): array
{
    return array_merge([
        'p1_production' => $p1,
        'p2_production' => $p2,
        'shifts' => 1,
        'postponed_flag' => 'NO',
        'postponed_pct' => 0,
    ], $overrides);
}

function manufacturingCogsSourcing(array $overrides = []): array
{
    return array_merge([
        'primary_supplier' => 'SUP001',
        'primary_alloc' => 1.0,
        'secondary_supplier' => 'NONE',
    ], $overrides);
}

function manufacturingCogsNotes(array $overrides = []): array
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

function manufacturingCogsAddDecisions(
    CourseQuarter $quarter,
    Firm $firm,
    array $forecasting,
    array $production,
    array $sourcing = [],
    array $notes = [],
    array $pricing = [],
): void {
    manufacturingCogsDecision($quarter, $firm, 'forecasting', $forecasting);
    manufacturingCogsDecision($quarter, $firm, 'pricing', $pricing ?: manufacturingCogsPricing());
    manufacturingCogsDecision($quarter, $firm, 'production', $production);
    manufacturingCogsDecision($quarter, $firm, 'sourcing', manufacturingCogsSourcing($sourcing));
    manufacturingCogsDecision($quarter, $firm, 'quality', ['inspection_level' => 'NONE']);
    manufacturingCogsDecision($quarter, $firm, 'notes_elections', manufacturingCogsNotes($notes));
}

function manufacturingCogsResult(CourseQuarter $quarter, Firm $firm): array
{
    return app(ManufacturingCFEngine::class)->calculate($quarter)[$firm->id];
}

function manufacturingCogsSetParameter(Scenario $scenario, string $key, int|float|string|bool $value): void
{
    ScenarioParameter::query()
        ->where('scenario_id', $scenario->id)
        ->where('parameter_key', $key)
        ->firstOrFail()
        ->forceFill(['parameter_value' => ['value' => $value]])
        ->save();
}

it('calculates supplier blending for primary and secondary suppliers', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext(3);
    [$primaryOnly, $fiftyFifty, $eightyTwenty] = $firms->all();

    manufacturingCogsAddDecisions($quarter, $primaryOnly, manufacturingCogsForecasting(), manufacturingCogsProduction(100), [
        'primary_supplier' => 'SUP001',
        'primary_alloc' => 1.0,
        'secondary_supplier' => 'NONE',
    ]);
    manufacturingCogsAddDecisions($quarter, $fiftyFifty, manufacturingCogsForecasting(), manufacturingCogsProduction(100), [
        'primary_supplier' => 'SUP001',
        'primary_alloc' => 0.5,
        'secondary_supplier' => 'SUP002',
    ]);
    manufacturingCogsAddDecisions($quarter, $eightyTwenty, manufacturingCogsForecasting(), manufacturingCogsProduction(100), [
        'primary_supplier' => 'SUP001',
        'primary_alloc' => 0.8,
        'secondary_supplier' => 'SUP002',
    ]);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$primaryOnly->id]['is_raw_mat'])->toBe(12000.0)
        ->and($results[$fiftyFifty->id]['is_raw_mat'])->toBe(15750.0)
        ->and($results[$eightyTwenty->id]['is_raw_mat'])->toBe(13500.0);
});

it('ignores primary allocation when secondary supplier is none for Apps Script parity', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext();
    $firm = $firms->first();

    manufacturingCogsAddDecisions($quarter, $firm, manufacturingCogsForecasting(), manufacturingCogsProduction(100), [
        'primary_supplier' => 'SUP005',
        'primary_alloc' => 0.7,
        'secondary_supplier' => 'NONE',
    ]);

    expect(manufacturingCogsResult($quarter, $firm)['is_raw_mat'])->toBe(15000.0);
});

it('calculates direct labor with overtime only for shift three', function (int $shifts, float $expectedLabor) {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext();
    $firm = $firms->first();

    manufacturingCogsAddDecisions(
        $quarter,
        $firm,
        manufacturingCogsForecasting(),
        manufacturingCogsProduction(100, 0, ['shifts' => $shifts]),
    );

    expect(manufacturingCogsResult($quarter, $firm)['is_labor'])->toBe($expectedLabor);
})->with([
    'one shift' => [1, 4500.0],
    'two shifts' => [2, 4500.0],
    'three shifts' => [3, 5625.0],
]);

it('calculates manufacturing overhead from the election rate', function (float $rate, float $expectedOverhead) {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext();
    $firm = $firms->first();

    manufacturingCogsAddDecisions(
        $quarter,
        $firm,
        manufacturingCogsForecasting(),
        manufacturingCogsProduction(100),
        notes: ['overhead_rate' => $rate],
    );

    expect(manufacturingCogsResult($quarter, $firm)['is_overhead'])->toBe($expectedOverhead);
})->with([
    'seventy five percent' => [0.75, 1125000.0],
    'fifty percent' => [0.50, 750000.0],
    'one hundred percent' => [1.00, 1500000.0],
]);

it('calculates ending inventory and avoids division by zero', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext(3);
    [$allSold, $someUnsold, $zeroProduction] = $firms->all();

    manufacturingCogsAddDecisions($quarter, $allSold, manufacturingCogsForecasting(10000), manufacturingCogsProduction(10000));
    manufacturingCogsAddDecisions($quarter, $someUnsold, manufacturingCogsForecasting(8000), manufacturingCogsProduction(10000), [
        'primary_supplier' => 'SUP005',
    ]);
    manufacturingCogsAddDecisions($quarter, $zeroProduction, manufacturingCogsForecasting(), manufacturingCogsProduction(0));

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$allSold->id]['is_end_inv'])->toBe(0.0)
        ->and($results[$someUnsold->id]['is_end_inv'])->toBe(690000.0)
        ->and($results[$zeroProduction->id]['is_end_inv'])->toBe(0.0);
});

it('calculates LIFO reserve only for LIFO inventory method', function (string $method, float $expectedLifo) {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext();
    $firm = $firms->first();

    manufacturingCogsAddDecisions(
        $quarter,
        $firm,
        manufacturingCogsForecasting(8000),
        manufacturingCogsProduction(10000),
        ['primary_supplier' => 'SUP005'],
        ['inv_method' => $method],
    );

    $result = manufacturingCogsResult($quarter, $firm);

    expect($result['is_lifo_adj'])->toBe($expectedLifo)
        ->and($result['n3_lifo_res'])->toBe($expectedLifo)
        ->and($result['n3_lifo_chg'])->toBe($expectedLifo);
})->with([
    'FIFO' => ['FIFO', 0.0],
    'LIFO' => ['LIFO', 9000.0],
    'Weighted Average' => ['Weighted Average', 0.0],
]);

it('calculates carrying costs according to carrying cost treatment', function (string $treatment, float $expectedCarry) {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext();
    $firm = $firms->first();

    manufacturingCogsAddDecisions(
        $quarter,
        $firm,
        manufacturingCogsForecasting(8000),
        manufacturingCogsProduction(10000),
        ['primary_supplier' => 'SUP005'],
        ['carry_cost_treat' => $treatment],
    );

    expect(manufacturingCogsResult($quarter, $firm)['is_carry'])->toBe($expectedCarry);
})->with([
    'period cost' => ['Period Cost (Expense)', 34500.0],
    'product cost' => ['Product Cost (Capitalize)', 0.0],
]);

it('calculates Note 3 inventory disaggregation', function () {
    ['course' => $course, 'quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext(4);
    [$postponedNo, $postponedYes, $destination, $shippingPoint] = $firms->all();

    manufacturingCogsAddDecisions($quarter, $postponedNo, manufacturingCogsForecasting(9000), manufacturingCogsProduction(10000), [
        'primary_supplier' => 'SUP005',
    ], ['proc_terms' => 'FOB Destination']);

    manufacturingCogsSetParameter($course->scenario, 'fixed_overhead_per_period', 850000);
    manufacturingCogsAddDecisions($quarter, $postponedYes, manufacturingCogsForecasting(9000), manufacturingCogsProduction(10000, 0, ['postponed_flag' => 'YES']), [], [
        'proc_terms' => 'FOB Destination',
    ]);

    manufacturingCogsAddDecisions($quarter, $destination, manufacturingCogsForecasting(), manufacturingCogsProduction(10000), [
        'primary_supplier' => 'SUP005',
    ], ['proc_terms' => 'FOB Destination']);
    manufacturingCogsAddDecisions($quarter, $shippingPoint, manufacturingCogsForecasting(), manufacturingCogsProduction(10000), [
        'primary_supplier' => 'SUP005',
    ], ['proc_terms' => 'FOB Shipping Point']);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$postponedNo->id]['n3_wip'])->toBe(0.0)
        ->and($results[$postponedNo->id]['n3_raw_mat'])->toBe(22500.0)
        ->and($results[$postponedNo->id]['n3_fg'])->toBeGreaterThanOrEqual(0)
        ->and($results[$postponedYes->id]['n3_wip'])->toBe(75000.0)
        ->and($results[$destination->id]['n3_in_transit'])->toBe(0.0)
        ->and($results[$shippingPoint->id]['n3_in_transit'])->toBe(120000.0)
        ->and($results[$shippingPoint->id]['n3_fg'])->toBeGreaterThanOrEqual(0);
});

it('handles combined election scenarios', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext(2);
    [$lifoCapitalizedShipping, $fifoPeriodDestination] = $firms->all();

    manufacturingCogsAddDecisions(
        $quarter,
        $lifoCapitalizedShipping,
        manufacturingCogsForecasting(8000),
        manufacturingCogsProduction(10000),
        ['primary_supplier' => 'SUP005'],
        [
            'inv_method' => 'LIFO',
            'carry_cost_treat' => 'Product Cost (Capitalize)',
            'proc_terms' => 'FOB Shipping Point',
        ],
    );
    manufacturingCogsAddDecisions(
        $quarter,
        $fifoPeriodDestination,
        manufacturingCogsForecasting(8000),
        manufacturingCogsProduction(10000),
        ['primary_supplier' => 'SUP005'],
        [
            'inv_method' => 'FIFO',
            'carry_cost_treat' => 'Period Cost (Expense)',
            'proc_terms' => 'FOB Destination',
        ],
    );

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$lifoCapitalizedShipping->id]['is_lifo_adj'])->toBe(9000.0)
        ->and($results[$lifoCapitalizedShipping->id]['is_carry'])->toBe(0.0)
        ->and($results[$lifoCapitalizedShipping->id]['n3_in_transit'])->toBe(120000.0)
        ->and($results[$fifoPeriodDestination->id]['is_lifo_adj'])->toBe(0.0)
        ->and($results[$fifoPeriodDestination->id]['is_carry'])->toBe(34500.0)
        ->and($results[$fifoPeriodDestination->id]['n3_in_transit'])->toBe(0.0);
});

it('preserves Task 81 outputs and keeps unrelated fields zero', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext();
    $firm = $firms->first();

    manufacturingCogsAddDecisions(
        $quarter,
        $firm,
        manufacturingCogsForecasting(10000),
        manufacturingCogsProduction(10000),
        ['primary_supplier' => 'SUP005'],
        [],
        manufacturingCogsPricing(500),
    );

    $result = manufacturingCogsResult($quarter, $firm);

    expect($result['is_p1_rev'])->toBe(5000000.0)
        ->and($result['n2_r1_p1'])->toBe(5000000.0)
        ->and($result['is_raw_mat'])->toBe(1500000.0);

    foreach (array_diff(ManufacturingCFEngine::FIELD_KEYS, [...manufacturingCogsTask81Keys(), ...manufacturingCogsTask82Keys(), ...manufacturingCogsTask83Keys(), ...manufacturingCogsTask84Keys(), ...manufacturingCogsTask85Keys(), ...manufacturingCogsTask86Keys()]) as $key) {
        expect($result[$key])->toBe(0.0);
    }

    expect($result['cf_equity'])->toBe(0.0)
        ->and($result['cf_disposal'])->toBe(0.0)
        ->and($result['n6_lease'])->toBe(0.0);
});

it('calculates multi-firm LIFO differences independently', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext(2);
    [$fifoFirm, $lifoFirm] = $firms->all();

    manufacturingCogsAddDecisions($quarter, $fifoFirm, manufacturingCogsForecasting(8000), manufacturingCogsProduction(10000), [
        'primary_supplier' => 'SUP005',
    ], ['inv_method' => 'FIFO']);
    manufacturingCogsAddDecisions($quarter, $lifoFirm, manufacturingCogsForecasting(8000), manufacturingCogsProduction(10000), [
        'primary_supplier' => 'SUP005',
    ], ['inv_method' => 'LIFO']);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$fifoFirm->id]['is_lifo_adj'])->toBe(0.0)
        ->and($results[$lifoFirm->id]['is_lifo_adj'])->toBe(9000.0);
});

it('persists Task 81 and Task 82 outputs idempotently', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingCogsContext();
    $firm = $firms->first();

    manufacturingCogsAddDecisions($quarter, $firm, manufacturingCogsForecasting(8000), manufacturingCogsProduction(10000), [
        'primary_supplier' => 'SUP005',
    ], ['inv_method' => 'LIFO']);

    $engine = app(ManufacturingCFEngine::class);
    $engine->persistEngineResults($quarter, $engine->calculate($quarter));

    $stored = EngineResult::query()->where('firm_id', $firm->id)->firstOrFail();

    expect($stored->results['is_p1_rev'])->toEqual(4000000.0)
        ->and($stored->results['is_lifo_adj'])->toEqual(9000.0);

    FirmQuarterDecision::query()
        ->where('firm_id', $firm->id)
        ->where('category', 'notes_elections')
        ->firstOrFail()
        ->forceFill(['decisions' => manufacturingCogsNotes(['inv_method' => 'FIFO'])])
        ->save();

    $engine->persistEngineResults($quarter, $engine->calculate($quarter));

    $updated = EngineResult::query()->where('firm_id', $firm->id)->firstOrFail();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($updated->id)->toBe($stored->id)
        ->and($updated->results['is_lifo_adj'])->toEqual(0.0);
});
