<?php

use App\Support\FinancialStatements\CashFlowStatementBuilder;

function cashFlowStatementBuilderValues(array $overrides = []): array
{
    return array_merge([
        'cf_net_income' => 500.0,
        'cf_depr' => 80.0,
        'cf_rou' => 10.0,
        'cf_lifo' => 5.0,
        'cf_ar_chg' => 40.0,
        'cf_inv_chg' => 30.0,
        'cf_prepaid_chg' => 20.0,
        'cf_ap_chg' => 25.0,
        'cf_accrued_chg' => 15.0,
        'cf_warranty_chg' => 10.0,
        'cf_def_rev_chg' => 8.0,
        'cf_excise_chg' => 7.0,
        'cf_capex_mfg' => 100.0,
        'cf_capex_tech' => 50.0,
        'cf_capex_dc' => 25.0,
        'cf_disposal' => 30.0,
        'cf_borrow_proc' => 200.0,
        'cf_borrow_repay' => 60.0,
        'cf_lease_pmt' => 20.0,
        'cf_equity' => 15.0,
        'cf_beg_cash' => 300.0,
        'bs_cash' => 825.0,
        'cf_cash_interest' => 22.0,
        'cf_cash_tax' => 55.0,
    ], $overrides);
}

function cashFlowLine(array $statement, string $label): float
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

it('computes operating cash using the approved sign logic', function () {
    $statement = app(CashFlowStatementBuilder::class)->build(cashFlowStatementBuilderValues());

    expect(cashFlowLine($statement, 'Net Cash Provided by Operating Activities'))->toBe(570.0)
        ->and(cashFlowLine($statement, 'Change in Accounts Receivable'))->toBe(-40.0);
});

it('computes investing cash correctly', function () {
    $statement = app(CashFlowStatementBuilder::class)->build(cashFlowStatementBuilderValues());

    expect(cashFlowLine($statement, 'Net Cash Used in Investing Activities'))->toBe(-145.0)
        ->and(cashFlowLine($statement, 'Manufacturing CapEx'))->toBe(-100.0);
});

it('computes financing cash correctly', function () {
    $statement = app(CashFlowStatementBuilder::class)->build(cashFlowStatementBuilderValues());

    expect(cashFlowLine($statement, 'Net Cash Provided by Financing Activities'))->toBe(135.0)
        ->and(cashFlowLine($statement, 'Debt Repayments'))->toBe(-60.0);
});

it('computes beginning cash net change and ending cash correctly', function () {
    $statement = app(CashFlowStatementBuilder::class)->build(cashFlowStatementBuilderValues());

    expect(cashFlowLine($statement, 'Beginning Cash'))->toBe(300.0)
        ->and(cashFlowLine($statement, 'Net Change in Cash'))->toBe(560.0)
        ->and(cashFlowLine($statement, 'Ending Cash'))->toBe(860.0);
});

it('computes cash difference against reported ending cash', function () {
    $statement = app(CashFlowStatementBuilder::class)->build(cashFlowStatementBuilderValues());

    expect(cashFlowLine($statement, 'Reported Ending Cash'))->toBe(825.0)
        ->and(cashFlowLine($statement, 'Cash Difference'))->toBe(35.0)
        ->and($statement['cash_difference'])->toBe(35.0);
});

it('handles missing result keys as zero for rendering safety', function () {
    $statement = app(CashFlowStatementBuilder::class)->build([
        'cf_net_income' => 250.0,
    ]);

    expect(cashFlowLine($statement, 'Net Income'))->toBe(250.0)
        ->and(cashFlowLine($statement, 'Net Cash Provided by Operating Activities'))->toBe(250.0)
        ->and(cashFlowLine($statement, 'Ending Cash'))->toBe(250.0)
        ->and(cashFlowLine($statement, 'Cash Difference'))->toBe(250.0);
});

it('does not mutate input results', function () {
    $results = cashFlowStatementBuilderValues();
    $original = $results;

    app(CashFlowStatementBuilder::class)->build($results);

    expect($results)->toBe($original);
});
