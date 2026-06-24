<?php

use App\Support\FinancialStatements\IncomeStatementBuilder;

function incomeStatementBuilderValues(array $overrides = []): array
{
    return array_merge([
        'is_p1_rev' => 1000.0,
        'is_p2_rev' => 500.0,
        'is_returns' => 100.0,
        'is_rebates' => 50.0,
        'is_raw_mat' => 300.0,
        'is_labor' => 200.0,
        'is_overhead' => 100.0,
        'is_end_inv' => 80.0,
        'is_lifo_adj' => 20.0,
        'is_carry' => 10.0,
        'is_marketing' => 40.0,
        'is_freight' => 30.0,
        'is_sl_penalties' => 20.0,
        'is_excise' => 10.0,
        'is_inspection' => 5.0,
        'is_admin' => 60.0,
        'is_warranty' => 15.0,
        'is_interest' => 25.0,
        'is_other' => 35.0,
        'is_tax' => 100.0,
    ], $overrides);
}

function incomeStatementLine(array $statement, string $label): float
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

it('computes net revenue correctly', function () {
    $statement = app(IncomeStatementBuilder::class)->build(incomeStatementBuilderValues());

    expect(incomeStatementLine($statement, 'Gross Revenue'))->toBe(1500.0)
        ->and(incomeStatementLine($statement, 'Net Revenue'))->toBe(1350.0);
});

it('computes total COGS correctly with ending inventory subtraction', function () {
    $statement = app(IncomeStatementBuilder::class)->build(incomeStatementBuilderValues());

    expect(incomeStatementLine($statement, 'Total COGS'))->toBe(550.0);
});

it('computes gross profit correctly', function () {
    $statement = app(IncomeStatementBuilder::class)->build(incomeStatementBuilderValues());

    expect(incomeStatementLine($statement, 'Gross Profit'))->toBe(800.0);
});

it('computes total operating expenses correctly', function () {
    $statement = app(IncomeStatementBuilder::class)->build(incomeStatementBuilderValues());

    expect(incomeStatementLine($statement, 'Total Operating Expenses'))->toBe(180.0);
});

it('computes operating income correctly', function () {
    $statement = app(IncomeStatementBuilder::class)->build(incomeStatementBuilderValues());

    expect(incomeStatementLine($statement, 'Operating Income'))->toBe(620.0);
});

it('computes pre-tax income correctly', function () {
    $statement = app(IncomeStatementBuilder::class)->build(incomeStatementBuilderValues());

    expect(incomeStatementLine($statement, 'Pre-Tax Income'))->toBe(560.0);
});

it('computes net income correctly', function () {
    $statement = app(IncomeStatementBuilder::class)->build(incomeStatementBuilderValues());

    expect(incomeStatementLine($statement, 'Net Income'))->toBe(460.0);
});

it('handles missing result keys as zero for rendering safety', function () {
    $statement = app(IncomeStatementBuilder::class)->build([
        'is_p1_rev' => 250.0,
    ]);

    expect(incomeStatementLine($statement, 'Product 1 Revenue'))->toBe(250.0)
        ->and(incomeStatementLine($statement, 'Product 2 Revenue'))->toBe(0.0)
        ->and(incomeStatementLine($statement, 'Net Income'))->toBe(250.0);
});

it('does not mutate input results', function () {
    $results = incomeStatementBuilderValues();
    $original = $results;

    app(IncomeStatementBuilder::class)->build($results);

    expect($results)->toBe($original);
});
