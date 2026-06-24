<?php

use App\Support\FinancialStatements\BalanceSheetBuilder;

function balanceSheetBuilderValues(array $overrides = []): array
{
    return array_merge([
        'bs_cash' => 100.0,
        'bs_ar' => 200.0,
        'bs_inventory' => 300.0,
        'bs_prepaid' => 40.0,
        'bs_ppe_gross' => 1000.0,
        'bs_accum_depr' => 250.0,
        'bs_rou' => 120.0,
        'bs_tech_net' => 80.0,
        'bs_ap' => 90.0,
        'bs_wages' => 30.0,
        'bs_mkt' => 20.0,
        'bs_warranty_res' => 10.0,
        'bs_sl_accrual' => 5.0,
        'bs_excise' => 15.0,
        'bs_curr_ltd' => 50.0,
        'bs_def_rev' => 25.0,
        'bs_ltd' => 400.0,
        'bs_lease' => 100.0,
        'bs_dtl' => 60.0,
        'bs_common' => 500.0,
        'bs_retained' => 200.0,
        'bs_curr_ni' => 85.0,
    ], $overrides);
}

function balanceSheetLine(array $statement, string $label): float
{
    foreach ($statement['sections'] as $section) {
        foreach ($section['rows'] as $row) {
            if ($row['label'] === $label) {
                return $row['value'];
            }
        }
    }

    throw new RuntimeException("Line {$label} not found.");
}

it('computes total current assets correctly', function () {
    $statement = app(BalanceSheetBuilder::class)->build(balanceSheetBuilderValues());

    expect(balanceSheetLine($statement, 'Total Current Assets'))->toBe(640.0);
});

it('computes net PP&E correctly by subtracting accumulated depreciation', function () {
    $statement = app(BalanceSheetBuilder::class)->build(balanceSheetBuilderValues());

    expect(balanceSheetLine($statement, 'Net PP&E'))->toBe(750.0);
});

it('computes total long-term assets correctly', function () {
    $statement = app(BalanceSheetBuilder::class)->build(balanceSheetBuilderValues());

    expect(balanceSheetLine($statement, 'Total Long-Term Assets'))->toBe(950.0);
});

it('computes total assets correctly', function () {
    $statement = app(BalanceSheetBuilder::class)->build(balanceSheetBuilderValues());

    expect(balanceSheetLine($statement, 'Total Assets'))->toBe(1590.0);
});

it('computes current liabilities correctly', function () {
    $statement = app(BalanceSheetBuilder::class)->build(balanceSheetBuilderValues());

    expect(balanceSheetLine($statement, 'Total Current Liabilities'))->toBe(245.0);
});

it('computes long-term liabilities correctly', function () {
    $statement = app(BalanceSheetBuilder::class)->build(balanceSheetBuilderValues());

    expect(balanceSheetLine($statement, 'Total Long-Term Liabilities'))->toBe(560.0);
});

it('computes total liabilities correctly', function () {
    $statement = app(BalanceSheetBuilder::class)->build(balanceSheetBuilderValues());

    expect(balanceSheetLine($statement, 'Total Liabilities'))->toBe(805.0);
});

it('computes total equity correctly', function () {
    $statement = app(BalanceSheetBuilder::class)->build(balanceSheetBuilderValues());

    expect(balanceSheetLine($statement, 'Total Equity'))->toBe(785.0);
});

it('computes liabilities and equity correctly', function () {
    $statement = app(BalanceSheetBuilder::class)->build(balanceSheetBuilderValues());

    expect(balanceSheetLine($statement, 'Total Liabilities and Equity'))->toBe(1590.0);
});

it('computes balance difference correctly', function () {
    $statement = app(BalanceSheetBuilder::class)->build(balanceSheetBuilderValues([
        'bs_curr_ni' => 80.0,
    ]));

    expect(balanceSheetLine($statement, 'Balance Difference'))->toBe(5.0)
        ->and($statement['balance_difference'])->toBe(5.0);
});

it('handles missing result keys as zero for rendering safety', function () {
    $statement = app(BalanceSheetBuilder::class)->build([
        'bs_cash' => 250.0,
    ]);

    expect(balanceSheetLine($statement, 'Cash and Equivalents'))->toBe(250.0)
        ->and(balanceSheetLine($statement, 'Accounts Receivable'))->toBe(0.0)
        ->and(balanceSheetLine($statement, 'Total Assets'))->toBe(250.0)
        ->and(balanceSheetLine($statement, 'Balance Difference'))->toBe(250.0);
});

it('does not mutate input results', function () {
    $results = balanceSheetBuilderValues();
    $original = $results;

    app(BalanceSheetBuilder::class)->build($results);

    expect($results)->toBe($original);
});
