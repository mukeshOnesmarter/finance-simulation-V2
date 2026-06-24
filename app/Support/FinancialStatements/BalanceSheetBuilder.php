<?php

namespace App\Support\FinancialStatements;

use App\Models\EngineResult;

class BalanceSheetBuilder
{
    /**
     * @param EngineResult|array<string, mixed> $source
     * @return array{sections: array<int, array{title: string, rows: array<int, array{label: string, value: float, key?: string, total?: bool}>}>, balance_difference: float}
     */
    public function build(EngineResult|array $source): array
    {
        $results = $source instanceof EngineResult ? ($source->results ?? []) : $source;

        $totalCurrentAssets = $this->value($results, 'bs_cash')
            + $this->value($results, 'bs_ar')
            + $this->value($results, 'bs_inventory')
            + $this->value($results, 'bs_prepaid');
        $netPpe = $this->value($results, 'bs_ppe_gross') - $this->value($results, 'bs_accum_depr');
        $totalLongTermAssets = $netPpe
            + $this->value($results, 'bs_rou')
            + $this->value($results, 'bs_tech_net');
        $totalAssets = $totalCurrentAssets + $totalLongTermAssets;

        $totalCurrentLiabilities = $this->value($results, 'bs_ap')
            + $this->value($results, 'bs_wages')
            + $this->value($results, 'bs_mkt')
            + $this->value($results, 'bs_warranty_res')
            + $this->value($results, 'bs_sl_accrual')
            + $this->value($results, 'bs_excise')
            + $this->value($results, 'bs_curr_ltd')
            + $this->value($results, 'bs_def_rev');
        $totalLongTermLiabilities = $this->value($results, 'bs_ltd')
            + $this->value($results, 'bs_lease')
            + $this->value($results, 'bs_dtl');
        $totalLiabilities = $totalCurrentLiabilities + $totalLongTermLiabilities;
        $totalEquity = $this->value($results, 'bs_common')
            + $this->value($results, 'bs_retained')
            + $this->value($results, 'bs_curr_ni');
        $totalLiabilitiesAndEquity = $totalLiabilities + $totalEquity;
        $balanceDifference = $totalAssets - $totalLiabilitiesAndEquity;

        return [
            'sections' => [
                [
                    'title' => 'Current Assets',
                    'rows' => [
                        $this->line('Cash and Equivalents', $this->value($results, 'bs_cash'), 'bs_cash'),
                        $this->line('Accounts Receivable', $this->value($results, 'bs_ar'), 'bs_ar'),
                        $this->line('Inventory', $this->value($results, 'bs_inventory'), 'bs_inventory'),
                        $this->line('Prepaid Expenses', $this->value($results, 'bs_prepaid'), 'bs_prepaid'),
                        $this->line('Total Current Assets', $totalCurrentAssets, total: true),
                    ],
                ],
                [
                    'title' => 'Long-Term Assets',
                    'rows' => [
                        $this->line('Gross PP&E', $this->value($results, 'bs_ppe_gross'), 'bs_ppe_gross'),
                        $this->line('Less: Accumulated Depreciation', $this->value($results, 'bs_accum_depr'), 'bs_accum_depr'),
                        $this->line('Net PP&E', $netPpe, total: true),
                        $this->line('Right-of-Use Asset', $this->value($results, 'bs_rou'), 'bs_rou'),
                        $this->line('Net Technology Asset', $this->value($results, 'bs_tech_net'), 'bs_tech_net'),
                        $this->line('Total Long-Term Assets', $totalLongTermAssets, total: true),
                    ],
                ],
                [
                    'title' => 'Total Assets',
                    'rows' => [
                        $this->line('Total Assets', $totalAssets, total: true),
                    ],
                ],
                [
                    'title' => 'Current Liabilities',
                    'rows' => [
                        $this->line('Accounts Payable', $this->value($results, 'bs_ap'), 'bs_ap'),
                        $this->line('Wages Payable', $this->value($results, 'bs_wages'), 'bs_wages'),
                        $this->line('Marketing Accruals', $this->value($results, 'bs_mkt'), 'bs_mkt'),
                        $this->line('Warranty Reserve', $this->value($results, 'bs_warranty_res'), 'bs_warranty_res'),
                        $this->line('Service-Level Accrual', $this->value($results, 'bs_sl_accrual'), 'bs_sl_accrual'),
                        $this->line('Excise Accrual', $this->value($results, 'bs_excise'), 'bs_excise'),
                        $this->line('Current Portion of Long-Term Debt', $this->value($results, 'bs_curr_ltd'), 'bs_curr_ltd'),
                        $this->line('Deferred Revenue', $this->value($results, 'bs_def_rev'), 'bs_def_rev'),
                        $this->line('Total Current Liabilities', $totalCurrentLiabilities, total: true),
                    ],
                ],
                [
                    'title' => 'Long-Term Liabilities',
                    'rows' => [
                        $this->line('Long-Term Debt', $this->value($results, 'bs_ltd'), 'bs_ltd'),
                        $this->line('Lease Liability', $this->value($results, 'bs_lease'), 'bs_lease'),
                        $this->line('Deferred Tax Liability', $this->value($results, 'bs_dtl'), 'bs_dtl'),
                        $this->line('Total Long-Term Liabilities', $totalLongTermLiabilities, total: true),
                    ],
                ],
                [
                    'title' => 'Total Liabilities',
                    'rows' => [
                        $this->line('Total Liabilities', $totalLiabilities, total: true),
                    ],
                ],
                [
                    'title' => 'Equity',
                    'rows' => [
                        $this->line('Common Stock', $this->value($results, 'bs_common'), 'bs_common'),
                        $this->line('Retained Earnings', $this->value($results, 'bs_retained'), 'bs_retained'),
                        $this->line('Current Net Income', $this->value($results, 'bs_curr_ni'), 'bs_curr_ni'),
                        $this->line('Total Equity', $totalEquity, total: true),
                    ],
                ],
                [
                    'title' => 'Total Liabilities and Equity',
                    'rows' => [
                        $this->line('Total Liabilities and Equity', $totalLiabilitiesAndEquity, total: true),
                    ],
                ],
                [
                    'title' => 'Reconciliation',
                    'rows' => [
                        $this->line('Balance Difference', $balanceDifference, total: true),
                    ],
                ],
            ],
            'balance_difference' => $balanceDifference,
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
