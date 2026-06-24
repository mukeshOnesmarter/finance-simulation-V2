<?php

namespace App\Support\FinancialStatements;

use App\Models\EngineResult;

class IncomeStatementBuilder
{
    /**
     * @param EngineResult|array<string, mixed> $source
     * @return array{sections: array<int, array{title: string, rows: array<int, array{label: string, value: float, key?: string, total?: bool}>}>}
     */
    public function build(EngineResult|array $source): array
    {
        $results = $source instanceof EngineResult ? ($source->results ?? []) : $source;

        $grossRevenue = $this->value($results, 'is_p1_rev') + $this->value($results, 'is_p2_rev');
        $netRevenue = $grossRevenue - $this->value($results, 'is_returns') - $this->value($results, 'is_rebates');
        $totalCogs = $this->value($results, 'is_raw_mat')
            + $this->value($results, 'is_labor')
            + $this->value($results, 'is_overhead')
            - $this->value($results, 'is_end_inv')
            + $this->value($results, 'is_lifo_adj')
            + $this->value($results, 'is_carry');
        $grossProfit = $netRevenue - $totalCogs;
        $totalOperatingExpenses = $this->value($results, 'is_marketing')
            + $this->value($results, 'is_freight')
            + $this->value($results, 'is_sl_penalties')
            + $this->value($results, 'is_excise')
            + $this->value($results, 'is_inspection')
            + $this->value($results, 'is_admin')
            + $this->value($results, 'is_warranty');
        $operatingIncome = $grossProfit - $totalOperatingExpenses;
        $preTaxIncome = $operatingIncome - $this->value($results, 'is_interest') - $this->value($results, 'is_other');
        $netIncome = $preTaxIncome - $this->value($results, 'is_tax');

        return [
            'sections' => [
                [
                    'title' => 'Revenue',
                    'rows' => [
                        $this->line('Product 1 Revenue', $this->value($results, 'is_p1_rev'), 'is_p1_rev'),
                        $this->line('Product 2 Revenue', $this->value($results, 'is_p2_rev'), 'is_p2_rev'),
                        $this->line('Gross Revenue', $grossRevenue, total: true),
                        $this->line('Returns and Allowances', $this->value($results, 'is_returns'), 'is_returns'),
                        $this->line('Rebates', $this->value($results, 'is_rebates'), 'is_rebates'),
                        $this->line('Net Revenue', $netRevenue, total: true),
                    ],
                ],
                [
                    'title' => 'Cost of Goods Sold',
                    'rows' => [
                        $this->line('Raw Materials', $this->value($results, 'is_raw_mat'), 'is_raw_mat'),
                        $this->line('Direct Labor', $this->value($results, 'is_labor'), 'is_labor'),
                        $this->line('Manufacturing Overhead', $this->value($results, 'is_overhead'), 'is_overhead'),
                        $this->line('Less: Ending Inventory', $this->value($results, 'is_end_inv'), 'is_end_inv'),
                        $this->line('LIFO Adjustment', $this->value($results, 'is_lifo_adj'), 'is_lifo_adj'),
                        $this->line('Inventory Carrying Cost', $this->value($results, 'is_carry'), 'is_carry'),
                        $this->line('Total COGS', $totalCogs, total: true),
                    ],
                ],
                [
                    'title' => 'Gross Profit',
                    'rows' => [
                        $this->line('Gross Profit', $grossProfit, total: true),
                    ],
                ],
                [
                    'title' => 'Operating Expenses',
                    'rows' => [
                        $this->line('Marketing', $this->value($results, 'is_marketing'), 'is_marketing'),
                        $this->line('Freight', $this->value($results, 'is_freight'), 'is_freight'),
                        $this->line('Service Level Penalties', $this->value($results, 'is_sl_penalties'), 'is_sl_penalties'),
                        $this->line('Excise Duty', $this->value($results, 'is_excise'), 'is_excise'),
                        $this->line('Inspection', $this->value($results, 'is_inspection'), 'is_inspection'),
                        $this->line('Administrative / Depreciation', $this->value($results, 'is_admin'), 'is_admin'),
                        $this->line('Warranty Expense', $this->value($results, 'is_warranty'), 'is_warranty'),
                        $this->line('Total Operating Expenses', $totalOperatingExpenses, total: true),
                    ],
                ],
                [
                    'title' => 'Operating Income',
                    'rows' => [
                        $this->line('Operating Income', $operatingIncome, total: true),
                    ],
                ],
                [
                    'title' => 'Below the Line',
                    'rows' => [
                        $this->line('Interest Expense', $this->value($results, 'is_interest'), 'is_interest'),
                        $this->line('Other Expense / Income', $this->value($results, 'is_other'), 'is_other'),
                        $this->line('Pre-Tax Income', $preTaxIncome, total: true),
                        $this->line('Tax Expense', $this->value($results, 'is_tax'), 'is_tax'),
                        $this->line('Net Income', $netIncome, total: true),
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $results
     */
    private function value(array $results, string $key): float
    {
        return (float) ($results[$key] ?? 0.0);
    }

    /**
     * @return array{label: string, value: float, key?: string, total?: bool}
     */
    private function line(string $label, float $value, ?string $key = null, bool $total = false): array
    {
        $line = [
            'label' => $label,
            'value' => $value,
        ];

        if ($key !== null) {
            $line['key'] = $key;
        }

        if ($total) {
            $line['total'] = true;
        }

        return $line;
    }
}
