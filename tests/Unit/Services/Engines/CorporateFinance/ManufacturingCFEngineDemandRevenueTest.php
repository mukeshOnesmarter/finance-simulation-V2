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

function manufacturingDemandRevenueKeys(): array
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

function manufacturingDemandRevenueCogsKeys(): array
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

function manufacturingDemandRevenueOpExWarrantyKeys(): array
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

function manufacturingDemandRevenueBelowTheLineKeys(): array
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

function manufacturingDemandRevenueBalanceSheetKeys(): array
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

function manufacturingDemandRevenueCashFlowDebtKeys(): array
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

function manufacturingDemandRevenueScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

function manufacturingDemandRevenueContext(int $firmCount = 1): array
{
    $course = Course::factory()->create([
        'scenario_id' => manufacturingDemandRevenueScenario()->id,
        'name' => 'Manufacturing Demand Revenue Course',
    ]);
    $quarter = CourseQuarter::factory()->for($course)->quarterNumber(1)->create();
    $firms = Firm::factory()
        ->count($firmCount)
        ->sequence(...array_map(fn (int $number): array => ['firm_number' => $number], range(1, $firmCount)))
        ->for($course)
        ->create();

    return compact('course', 'quarter', 'firms');
}

function manufacturingDemandRevenueDecision(CourseQuarter $quarter, Firm $firm, string $category, array $decisions): void
{
    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => $category,
            'decisions' => $decisions,
        ]);
}

function manufacturingDemandRevenueForecasting(array $overrides = []): array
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

function manufacturingDemandRevenuePricing(array $overrides = []): array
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

function manufacturingDemandRevenueProduction(float|int $p1 = 0, float|int $p2 = 0): array
{
    return [
        'p1_production' => $p1,
        'p2_production' => $p2,
        'shifts' => 1,
        'postponed_flag' => 'NO',
        'postponed_pct' => 0,
    ];
}

function manufacturingDemandRevenueSourcing(string $supplier = 'SUP001'): array
{
    return [
        'primary_supplier' => $supplier,
        'primary_alloc' => 1.0,
        'secondary_supplier' => 'NONE',
    ];
}

function manufacturingDemandRevenueQuality(string $inspectionLevel = 'NONE'): array
{
    return ['inspection_level' => $inspectionLevel];
}

function manufacturingDemandRevenueAddCoreDecisions(
    CourseQuarter $quarter,
    Firm $firm,
    array $forecasting = [],
    array $pricing = [],
    array $production = [],
    string $supplier = 'SUP001',
    string $inspectionLevel = 'NONE',
): void {
    manufacturingDemandRevenueDecision($quarter, $firm, 'forecasting', manufacturingDemandRevenueForecasting($forecasting));
    manufacturingDemandRevenueDecision($quarter, $firm, 'pricing', manufacturingDemandRevenuePricing($pricing));
    manufacturingDemandRevenueDecision($quarter, $firm, 'production', $production ?: manufacturingDemandRevenueProduction());
    manufacturingDemandRevenueDecision($quarter, $firm, 'sourcing', manufacturingDemandRevenueSourcing($supplier));
    manufacturingDemandRevenueDecision($quarter, $firm, 'quality', manufacturingDemandRevenueQuality($inspectionLevel));
}

function manufacturingDemandRevenueResult(CourseQuarter $quarter, Firm $firm): array
{
    return app(ManufacturingCFEngine::class)->calculate($quarter)[$firm->id];
}

it('returns zero demand and revenue fields from all defaults without writing engine results', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect(EngineResult::query()->count())->toBe(0)
        ->and($results[$firm->id])->toHaveKeys(ManufacturingCFEngine::FIELD_KEYS);

    foreach (manufacturingDemandRevenueKeys() as $key) {
        expect($results[$firm->id][$key])->toBe(0.0);
    }
});

it('calculates baseline regional revenue rollups and non-zero full-inspection returns', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        [
            'forecast_p1_r1' => 3000,
            'forecast_p1_r2' => 3000,
            'forecast_p1_r3' => 4000,
        ],
        [
            'price_p1_r1' => 500,
            'price_p1_r2' => 500,
            'price_p1_r3' => 500,
        ],
        manufacturingDemandRevenueProduction(10000, 0),
        'SUP003',
        'FULL',
    );

    $result = manufacturingDemandRevenueResult($quarter, $firm);

    expect($result['n2_r1_p1'])->toBe(1500000.0)
        ->and($result['n2_r2_p1'])->toBe(1500000.0)
        ->and($result['n2_r3_p1'])->toBe(2000000.0)
        ->and($result['is_p1_rev'])->toBe(5000000.0)
        ->and($result['is_p2_rev'])->toBe(0.0)
        ->and($result['is_returns'])->toBe(450.0);
});

it('keeps demand equal to forecast when prices are exactly at base', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        ['forecast_p1_r1' => 1234],
        ['price_p1_r1' => 500],
        manufacturingDemandRevenueProduction(5000, 0),
    );

    $result = manufacturingDemandRevenueResult($quarter, $firm);

    expect($result['n2_r1_p1'])->toBe(617000.0);
});

it('applies negative price elasticity for prices above and below base', function (float $price, float $expectedDemand) {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        ['forecast_p1_r1' => 10000],
        ['price_p1_r1' => $price],
        manufacturingDemandRevenueProduction(20000, 0),
    );

    $result = manufacturingDemandRevenueResult($quarter, $firm);

    expect($result['n2_r1_p1'])->toBe($expectedDemand * $price);
})->with([
    'above base' => [550.0, (float) round(10000 * (1.1 ** -1.2))],
    'below base' => [450.0, (float) round(10000 * (0.9 ** -1.2))],
]);

it('constrains sold units to production when demand exceeds supply', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        ['forecast_p1_r1' => 1000],
        ['price_p1_r1' => 500],
        manufacturingDemandRevenueProduction(400, 0),
    );

    expect(manufacturingDemandRevenueResult($quarter, $firm)['n2_r1_p1'])->toBe(200000.0);
});

it('uses demand instead of production when demand is below supply', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        ['forecast_p1_r1' => 300],
        ['price_p1_r1' => 500],
        manufacturingDemandRevenueProduction(1000, 0),
    );

    expect(manufacturingDemandRevenueResult($quarter, $firm)['n2_r1_p1'])->toBe(150000.0);
});

it('allocates constrained units regionally with R3 as the exact remainder', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        [
            'forecast_p1_r1' => 1,
            'forecast_p1_r2' => 1,
            'forecast_p1_r3' => 1,
        ],
        [
            'price_p1_r1' => 500,
            'price_p1_r2' => 500,
            'price_p1_r3' => 500,
        ],
        manufacturingDemandRevenueProduction(2, 0),
    );

    $result = manufacturingDemandRevenueResult($quarter, $firm);

    expect($result['n2_r1_p1'])->toBe(500.0)
        ->and($result['n2_r2_p1'])->toBe(500.0)
        ->and($result['n2_r3_p1'])->toBe(0.0)
        ->and(($result['n2_r1_p1'] + $result['n2_r2_p1'] + $result['n2_r3_p1']) / 500)->toBe(2.0);
});

it('handles zero product demand without division by zero', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        [],
        [],
        manufacturingDemandRevenueProduction(1000, 1000),
    );

    $result = manufacturingDemandRevenueResult($quarter, $firm);

    expect($result['n2_r1_p1'])->toBe(0.0)
        ->and($result['n2_r2_p1'])->toBe(0.0)
        ->and($result['n2_r3_p1'])->toBe(0.0)
        ->and($result['is_returns'])->toBe(0.0);
});

it('calculates returns with SUP004 basic inspection', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        [
            'forecast_p1_r1' => 200000,
            'forecast_p2_r1' => 200000,
        ],
        [
            'price_p1_r1' => 600,
            'price_p2_r1' => 600,
        ],
        manufacturingDemandRevenueProduction(50000, 50000),
        'SUP004',
        'BASIC',
    );

    expect(manufacturingDemandRevenueResult($quarter, $firm)['is_returns'])->toBe(135000.0);
});

it('calculates returns with SUP003 full inspection', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        [
            'forecast_p1_r1' => 20000,
            'forecast_p2_r1' => 20000,
        ],
        [
            'price_p1_r1' => 600,
            'price_p2_r1' => 600,
        ],
        manufacturingDemandRevenueProduction(5000, 5000),
        'SUP003',
        'FULL',
    );

    expect(manufacturingDemandRevenueResult($quarter, $firm)['is_returns'])->toBe(540.0);
});

it('uses zero average price when no units are sold', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        ['forecast_p1_r1' => 1000],
        ['price_p1_r1' => 500],
        manufacturingDemandRevenueProduction(0, 0),
        'SUP004',
        'BASIC',
    );

    expect(manufacturingDemandRevenueResult($quarter, $firm)['is_returns'])->toBe(0.0);
});

it('calculates rebates as positive magnitudes and mirrors note two rebate added', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        [
            'forecast_p1_r1' => 2000,
        ],
        [
            'price_p1_r1' => 500,
        ],
        manufacturingDemandRevenueProduction(2000, 0),
    );

    $result = manufacturingDemandRevenueResult($quarter, $firm);

    expect($result['is_p1_rev'])->toBe(1000000.0)
        ->and($result['is_rebates'])->toBe(20000.0)
        ->and($result['n2_rebate_added'])->toBe(20000.0)
        ->and($result['is_rebates'])->toBe($result['n2_rebate_added'])
        ->and($result['is_returns'])->toBeGreaterThanOrEqual(0)
        ->and($result['is_rebates'])->toBeGreaterThanOrEqual(0);
});

it('keeps fields outside demand revenue COGS and OpEx isolated at zero', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        ['forecast_p1_r1' => 1000],
        ['price_p1_r1' => 500],
        manufacturingDemandRevenueProduction(1000, 0),
    );

    $result = manufacturingDemandRevenueResult($quarter, $firm);

    foreach (array_diff(ManufacturingCFEngine::FIELD_KEYS, [...manufacturingDemandRevenueKeys(), ...manufacturingDemandRevenueCogsKeys(), ...manufacturingDemandRevenueOpExWarrantyKeys(), ...manufacturingDemandRevenueBelowTheLineKeys(), ...manufacturingDemandRevenueBalanceSheetKeys(), ...manufacturingDemandRevenueCashFlowDebtKeys()]) as $key) {
        expect($result[$key])->toBe(0.0);
    }

    expect($result['cf_equity'])->toBe(0.0)
        ->and($result['cf_disposal'])->toBe(0.0)
        ->and($result['n6_lease'])->toBe(0.0);
});

it('calculates each firm independently in a multi-firm quarter', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext(2);
    [$firmA, $firmB] = $firms->all();

    manufacturingDemandRevenueAddCoreDecisions($quarter, $firmA, ['forecast_p1_r1' => 100], ['price_p1_r1' => 500], manufacturingDemandRevenueProduction(100, 0));
    manufacturingDemandRevenueAddCoreDecisions($quarter, $firmB, ['forecast_p1_r1' => 300], ['price_p1_r1' => 500], manufacturingDemandRevenueProduction(300, 0));

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results[$firmA->id]['is_p1_rev'])->toBe(50000.0)
        ->and($results[$firmB->id]['is_p1_rev'])->toBe(150000.0)
        ->and($results[$firmA->id]['is_p1_rev'])->not->toBe($results[$firmB->id]['is_p1_rev']);
});

it('persists computed demand and revenue values idempotently', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingDemandRevenueContext();
    $firm = $firms->first();

    manufacturingDemandRevenueAddCoreDecisions(
        $quarter,
        $firm,
        ['forecast_p1_r1' => 100],
        ['price_p1_r1' => 500],
        manufacturingDemandRevenueProduction(100, 0),
    );

    $engine = app(ManufacturingCFEngine::class);
    $results = $engine->calculate($quarter);
    $engine->persistEngineResults($quarter, $results);

    $stored = EngineResult::query()->where('firm_id', $firm->id)->firstOrFail();

    expect($stored->results['is_p1_rev'])->toEqual(50000.0);

    FirmQuarterDecision::query()
        ->where('firm_id', $firm->id)
        ->where('category', 'forecasting')
        ->firstOrFail()
        ->forceFill(['decisions' => manufacturingDemandRevenueForecasting(['forecast_p1_r1' => 200])])
        ->save();
    FirmQuarterDecision::query()
        ->where('firm_id', $firm->id)
        ->where('category', 'production')
        ->firstOrFail()
        ->forceFill(['decisions' => manufacturingDemandRevenueProduction(200, 0)])
        ->save();

    $engine->persistEngineResults($quarter, $engine->calculate($quarter));
    $updated = EngineResult::query()->where('firm_id', $firm->id)->firstOrFail();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($updated->id)->toBe($stored->id)
        ->and($updated->results['is_p1_rev'])->toEqual(100000.0);
});
