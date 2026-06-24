<?php

use App\Enums\CourseQuarterState;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\FinancialStatements\FirmComparisonBuilder;
use Illuminate\Support\Str;

function firmComparisonPayload(array $overrides = []): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), $overrides);
}

function firmComparisonQuarterForUnit(): CourseQuarter
{
    return new CourseQuarter([
        'id' => (string) Str::uuid(),
        'state' => CourseQuarterState::CLOSED,
    ]);
}

function firmComparisonFirmForUnit(string $name, int $firmNumber): Firm
{
    return new Firm([
        'id' => (string) Str::uuid(),
        'name' => $name,
        'firm_number' => $firmNumber,
    ]);
}

function firmComparisonResult(CourseQuarter $quarter, Firm $firm, array $results): EngineResult
{
    return new EngineResult([
        'id' => (string) Str::uuid(),
        'course_quarter_id' => $quarter->id,
        'firm_id' => $firm->id,
        'results' => $results,
    ]);
}

it('computes revenue profit margin liquidity debt and cash flow metrics', function () {
    $quarter = firmComparisonQuarterForUnit();
    $firm = firmComparisonFirmForUnit('Metric Firm', 1);
    $payload = firmComparisonPayload([
        'is_p1_rev' => 1000.0,
        'is_p2_rev' => 500.0,
        'is_returns' => 100.0,
        'is_rebates' => 50.0,
        'is_raw_mat' => 200.0,
        'is_labor' => 150.0,
        'is_overhead' => 100.0,
        'is_end_inv' => 40.0,
        'is_lifo_adj' => 10.0,
        'is_carry' => 5.0,
        'is_marketing' => 70.0,
        'is_freight' => 30.0,
        'is_sl_penalties' => 5.0,
        'is_excise' => 15.0,
        'is_inspection' => 20.0,
        'is_admin' => 60.0,
        'is_warranty' => 10.0,
        'is_interest' => 25.0,
        'is_other' => 5.0,
        'is_tax' => 40.0,
        'bs_cash' => 750.0,
        'n5_balance' => 300.0,
        'n5_cov_curr' => 2.5,
        'n5_cov_de' => 0.8,
        'cf_net_income' => 900.0,
        'cf_depr' => 40.0,
        'cf_rou' => 10.0,
        'cf_lifo' => 5.0,
        'cf_ar_chg' => 80.0,
        'cf_inv_chg' => 60.0,
        'cf_prepaid_chg' => 20.0,
        'cf_ap_chg' => 30.0,
        'cf_accrued_chg' => 15.0,
        'cf_warranty_chg' => 6.0,
        'cf_def_rev_chg' => 4.0,
        'cf_excise_chg' => 3.0,
    ]);
    $engineResult = firmComparisonResult($quarter, $firm, $payload);

    $row = (new FirmComparisonBuilder())->build($quarter, collect([$firm]), collect([$engineResult]))['rows'][0];

    expect($row['status'])->toBe('Complete')
        ->and($row['grossRevenue'])->toBe(1500.0)
        ->and($row['netRevenue'])->toBe(1350.0)
        ->and($row['totalCogs'])->toBe(425.0)
        ->and($row['grossProfit'])->toBe(925.0)
        ->and($row['totalOperatingExpenses'])->toBe(210.0)
        ->and($row['operatingIncome'])->toBe(715.0)
        ->and($row['netIncome'])->toBe(645.0)
        ->and($row['grossMargin'])->toBe(925.0 / 1350.0)
        ->and($row['operatingMargin'])->toBe(715.0 / 1350.0)
        ->and($row['netMargin'])->toBe(645.0 / 1350.0)
        ->and($row['cash'])->toBe(750.0)
        ->and($row['endingCash'])->toBe(750.0)
        ->and($row['debt'])->toBe(300.0)
        ->and($row['currentRatio'])->toBe(2.5)
        ->and($row['debtToEquity'])->toBe(0.8)
        ->and($row['operatingCashFlow'])->toBe(853.0);
});

it('handles zero net revenue and missing keys safely', function () {
    $quarter = firmComparisonQuarterForUnit();
    $firm = firmComparisonFirmForUnit('Zero Firm', 1);
    $engineResult = firmComparisonResult($quarter, $firm, []);

    $row = (new FirmComparisonBuilder())->build($quarter, collect([$firm]), collect([$engineResult]))['rows'][0];

    expect($row['netRevenue'])->toBe(0.0)
        ->and($row['grossMargin'])->toBe(0.0)
        ->and($row['operatingMargin'])->toBe(0.0)
        ->and($row['netMargin'])->toBe(0.0)
        ->and($row['cash'])->toBe(0.0)
        ->and($row['operatingCashFlow'])->toBe(0.0);
});

it('computes complete missing and invalid result statuses', function () {
    $quarter = firmComparisonQuarterForUnit();
    $completeFirm = firmComparisonFirmForUnit('Complete Firm', 1);
    $missingFirm = firmComparisonFirmForUnit('Missing Firm', 2);
    $invalidFirm = firmComparisonFirmForUnit('Invalid Firm', 3);
    $complete = firmComparisonResult($quarter, $completeFirm, firmComparisonPayload());
    $invalid = firmComparisonResult($quarter, $invalidFirm, ['is_p1_rev' => 100.0]);

    $rows = collect((new FirmComparisonBuilder())->build(
        $quarter,
        collect([$completeFirm, $missingFirm, $invalidFirm]),
        collect([$complete, $invalid]),
    )['rows'])->keyBy(fn (array $row) => $row['firm']->id);

    expect($rows[$completeFirm->id]['status'])->toBe('Complete')
        ->and($rows[$missingFirm->id]['status'])->toBe('Missing')
        ->and($rows[$invalidFirm->id]['status'])->toBe('Invalid field count');
});

it('sorts rows by net income descending', function () {
    $quarter = firmComparisonQuarterForUnit();
    $lowFirm = firmComparisonFirmForUnit('Low Firm', 1);
    $highFirm = firmComparisonFirmForUnit('High Firm', 2);
    $midFirm = firmComparisonFirmForUnit('Mid Firm', 3);
    $low = firmComparisonResult($quarter, $lowFirm, firmComparisonPayload(['is_p1_rev' => 100.0]));
    $high = firmComparisonResult($quarter, $highFirm, firmComparisonPayload(['is_p1_rev' => 300.0]));
    $mid = firmComparisonResult($quarter, $midFirm, firmComparisonPayload(['is_p1_rev' => 200.0]));

    $rows = (new FirmComparisonBuilder())->build(
        $quarter,
        collect([$lowFirm, $highFirm, $midFirm]),
        collect([$low, $high, $mid]),
    )['rows'];

    expect(array_map(fn (array $row) => $row['firm']->name, $rows))
        ->toBe(['High Firm', 'Mid Firm', 'Low Firm']);
});

it('does not mutate EngineResult result payloads', function () {
    $quarter = firmComparisonQuarterForUnit();
    $firm = firmComparisonFirmForUnit('Immutable Firm', 1);
    $payload = firmComparisonPayload(['is_p1_rev' => 123.0]);
    $engineResult = firmComparisonResult($quarter, $firm, $payload);

    (new FirmComparisonBuilder())->build($quarter, collect([$firm]), collect([$engineResult]));

    expect($engineResult->results)->toEqual($payload);
});
