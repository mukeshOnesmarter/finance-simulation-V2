<?php

namespace App\Support\FinancialStatements;

use App\Models\EngineResult;

class CashFlowStatementBuilder
{
    /**
     * @param EngineResult|array<string, mixed> $source
     * @return array{sections: array<int, array{title: string, rows: array<int, array{label: string, value: float, key?: string, total?: bool}>}>, cash_difference: float}
     */
    public function build(EngineResult|array $source): array
    {
        $results = $source instanceof EngineResult ? ($source->results ?? []) : $source;

        $operatingCash = $this->value($results, 'cf_net_income')
            + $this->value($results, 'cf_depr')
            + $this->value($results, 'cf_rou')
            + $this->value($results, 'cf_lifo')
            - $this->value($results, 'cf_ar_chg')
            - $this->value($results, 'cf_inv_chg')
            - $this->value($results, 'cf_prepaid_chg')
            + $this->value($results, 'cf_ap_chg')
            + $this->value($results, 'cf_accrued_chg')
            + $this->value($results, 'cf_warranty_chg')
            + $this->value($results, 'cf_def_rev_chg')
            + $this->value($results, 'cf_excise_chg');

        $investingCash = -$this->value($results, 'cf_capex_mfg')
            - $this->value($results, 'cf_capex_tech')
            - $this->value($results, 'cf_capex_dc')
            + $this->value($results, 'cf_disposal');

        $financingCash = $this->value($results, 'cf_borrow_proc')
            - $this->value($results, 'cf_borrow_repay')
            - $this->value($results, 'cf_lease_pmt')
            + $this->value($results, 'cf_equity');

        $beginningCash = $this->value($results, 'cf_beg_cash');
        $netChangeInCash = $operatingCash + $investingCash + $financingCash;
        $endingCash = $beginningCash + $netChangeInCash;
        $reportedEndingCash = $this->value($results, 'bs_cash');
        $cashDifference = $endingCash - $reportedEndingCash;

        return [
            'sections' => [
                [
                    'title' => 'Operating Activities',
                    'rows' => [
                        $this->line('Net Income', $this->value($results, 'cf_net_income'), 'cf_net_income'),
                        $this->line('Depreciation Add-Back', $this->value($results, 'cf_depr'), 'cf_depr'),
                        $this->line('Right-of-Use Amortization', $this->value($results, 'cf_rou'), 'cf_rou'),
                        $this->line('LIFO Reserve Change', $this->value($results, 'cf_lifo'), 'cf_lifo'),
                        $this->line('Change in Accounts Receivable', -$this->value($results, 'cf_ar_chg'), 'cf_ar_chg'),
                        $this->line('Change in Inventory', -$this->value($results, 'cf_inv_chg'), 'cf_inv_chg'),
                        $this->line('Change in Prepaid Expenses', -$this->value($results, 'cf_prepaid_chg'), 'cf_prepaid_chg'),
                        $this->line('Change in Accounts Payable', $this->value($results, 'cf_ap_chg'), 'cf_ap_chg'),
                        $this->line('Change in Accrued Liabilities', $this->value($results, 'cf_accrued_chg'), 'cf_accrued_chg'),
                        $this->line('Change in Warranty Reserve', $this->value($results, 'cf_warranty_chg'), 'cf_warranty_chg'),
                        $this->line('Change in Deferred Revenue', $this->value($results, 'cf_def_rev_chg'), 'cf_def_rev_chg'),
                        $this->line('Change in Excise Accrual', $this->value($results, 'cf_excise_chg'), 'cf_excise_chg'),
                        $this->line('Net Cash Provided by Operating Activities', $operatingCash, total: true),
                    ],
                ],
                [
                    'title' => 'Investing Activities',
                    'rows' => [
                        $this->line('Manufacturing CapEx', -$this->value($results, 'cf_capex_mfg'), 'cf_capex_mfg'),
                        $this->line('Technology CapEx', -$this->value($results, 'cf_capex_tech'), 'cf_capex_tech'),
                        $this->line('Distribution Center CapEx', -$this->value($results, 'cf_capex_dc'), 'cf_capex_dc'),
                        $this->line('Disposal Proceeds', $this->value($results, 'cf_disposal'), 'cf_disposal'),
                        $this->line('Net Cash Used in Investing Activities', $investingCash, total: true),
                    ],
                ],
                [
                    'title' => 'Financing Activities',
                    'rows' => [
                        $this->line('Borrowing Proceeds', $this->value($results, 'cf_borrow_proc'), 'cf_borrow_proc'),
                        $this->line('Debt Repayments', -$this->value($results, 'cf_borrow_repay'), 'cf_borrow_repay'),
                        $this->line('Lease Payments', -$this->value($results, 'cf_lease_pmt'), 'cf_lease_pmt'),
                        $this->line('Equity Issuance / Dividends', $this->value($results, 'cf_equity'), 'cf_equity'),
                        $this->line('Net Cash Provided by Financing Activities', $financingCash, total: true),
                    ],
                ],
                [
                    'title' => 'Cash Reconciliation',
                    'rows' => [
                        $this->line('Beginning Cash', $beginningCash, 'cf_beg_cash'),
                        $this->line('Net Change in Cash', $netChangeInCash, total: true),
                        $this->line('Ending Cash', $endingCash, total: true),
                        $this->line('Reported Ending Cash', $reportedEndingCash, 'bs_cash'),
                        $this->line('Cash Difference', $cashDifference, total: true),
                    ],
                ],
                [
                    'title' => 'Cash Paid Disclosures',
                    'rows' => [
                        $this->line('Cash Paid for Interest', $this->value($results, 'cf_cash_interest'), 'cf_cash_interest'),
                        $this->line('Cash Paid for Taxes', $this->value($results, 'cf_cash_tax'), 'cf_cash_tax'),
                    ],
                ],
            ],
            'cash_difference' => $cashDifference,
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
