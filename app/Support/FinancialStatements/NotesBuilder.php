<?php

namespace App\Support\FinancialStatements;

use App\Models\EngineResult;

class NotesBuilder
{
    /**
     * @param EngineResult|array<string, mixed> $source
     * @return array{notes: array<int, array{title: string, sections: array<int, array{title: string, rows: array<int, array{label: string, value: float, key?: string, computed?: bool}>}>}>}
     */
    public function build(EngineResult|array $source): array
    {
        $results = $source instanceof EngineResult ? ($source->results ?? []) : $source;

        $closingRebate = $this->value($results, 'n2_rebate_open')
            + $this->value($results, 'n2_rebate_added')
            - $this->value($results, 'n2_rebate_paid');

        $totalInventory = $this->value($results, 'n3_raw_mat')
            + $this->value($results, 'n3_wip')
            + $this->value($results, 'n3_fg')
            + $this->value($results, 'n3_in_transit');

        return [
            'notes' => [
                [
                    'title' => 'Note 2 - Revenue Disaggregation and Rebates',
                    'sections' => [
                        [
                            'title' => 'Revenue Disaggregation',
                            'rows' => [
                                $this->line('R1 P1 Revenue', $this->value($results, 'n2_r1_p1'), 'n2_r1_p1'),
                                $this->line('R1 P2 Revenue', $this->value($results, 'n2_r1_p2'), 'n2_r1_p2'),
                                $this->line('R2 P1 Revenue', $this->value($results, 'n2_r2_p1'), 'n2_r2_p1'),
                                $this->line('R2 P2 Revenue', $this->value($results, 'n2_r2_p2'), 'n2_r2_p2'),
                                $this->line('R3 P1 Revenue', $this->value($results, 'n2_r3_p1'), 'n2_r3_p1'),
                                $this->line('R3 P2 Revenue', $this->value($results, 'n2_r3_p2'), 'n2_r3_p2'),
                            ],
                        ],
                        [
                            'title' => 'Rebate Liability',
                            'rows' => [
                                $this->line('Opening Rebate Liability', $this->value($results, 'n2_rebate_open'), 'n2_rebate_open'),
                                $this->line('Rebates Added', $this->value($results, 'n2_rebate_added'), 'n2_rebate_added'),
                                $this->line('Rebates Paid', $this->value($results, 'n2_rebate_paid'), 'n2_rebate_paid'),
                                $this->line('Closing Rebate Liability', $closingRebate, computed: true),
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Note 3 - Inventory',
                    'sections' => [
                        [
                            'title' => 'Inventory',
                            'rows' => [
                                $this->line('Raw Materials', $this->value($results, 'n3_raw_mat'), 'n3_raw_mat'),
                                $this->line('Work in Process', $this->value($results, 'n3_wip'), 'n3_wip'),
                                $this->line('Finished Goods', $this->value($results, 'n3_fg'), 'n3_fg'),
                                $this->line('In Transit', $this->value($results, 'n3_in_transit'), 'n3_in_transit'),
                                $this->line('LIFO Reserve', $this->value($results, 'n3_lifo_res'), 'n3_lifo_res'),
                                $this->line('LIFO Reserve Change', $this->value($results, 'n3_lifo_chg'), 'n3_lifo_chg'),
                                $this->line('Overhead Absorbed', $this->value($results, 'n3_overhead'), 'n3_overhead'),
                                $this->line('Total Inventory Disclosure', $totalInventory, computed: true),
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Note 4 - PP&E',
                    'sections' => [
                        [
                            'title' => 'PP&E',
                            'rows' => [
                                $this->line('Manufacturing Gross', $this->value($results, 'n4_mfg_gross'), 'n4_mfg_gross'),
                                $this->line('Manufacturing Depreciation', $this->value($results, 'n4_mfg_depr'), 'n4_mfg_depr'),
                                $this->line('Manufacturing Net', $this->value($results, 'n4_mfg_net'), 'n4_mfg_net'),
                                $this->line('Technology Gross', $this->value($results, 'n4_tech_gross'), 'n4_tech_gross'),
                                $this->line('Technology Depreciation', $this->value($results, 'n4_tech_depr'), 'n4_tech_depr'),
                                $this->line('Technology Net', $this->value($results, 'n4_tech_net'), 'n4_tech_net'),
                                $this->line('DC Gross', $this->value($results, 'n4_dc_gross'), 'n4_dc_gross'),
                                $this->line('DC Depreciation', $this->value($results, 'n4_dc_depr'), 'n4_dc_depr'),
                                $this->line('DC Net', $this->value($results, 'n4_dc_net'), 'n4_dc_net'),
                                $this->line('Construction in Progress', $this->value($results, 'n4_cwip'), 'n4_cwip'),
                                $this->line('Disposal NBV', $this->value($results, 'n4_disposal_nbv'), 'n4_disposal_nbv'),
                                $this->line('Disposal Proceeds', $this->value($results, 'n4_disposal_proc'), 'n4_disposal_proc'),
                                $this->line('Disposal Gain/Loss', $this->value($results, 'n4_disposal_gain'), 'n4_disposal_gain'),
                                $this->line('Utilization Rate', $this->value($results, 'n4_util_rate'), 'n4_util_rate'),
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Note 5 - Debt and Covenants',
                    'sections' => [
                        [
                            'title' => 'Debt and Covenants',
                            'rows' => [
                                $this->line('Debt Balance', $this->value($results, 'n5_balance'), 'n5_balance'),
                                $this->line('Interest Rate', $this->value($results, 'n5_rate'), 'n5_rate'),
                                $this->line('Borrowing Limit', $this->value($results, 'n5_limit'), 'n5_limit'),
                                $this->line('Auto Draw', $this->value($results, 'n5_auto_draw'), 'n5_auto_draw'),
                                $this->line('Draw Rate', $this->value($results, 'n5_draw_rate'), 'n5_draw_rate'),
                                $this->line('Maturity Year 1', $this->value($results, 'n5_mat_y1'), 'n5_mat_y1'),
                                $this->line('Maturity Year 2', $this->value($results, 'n5_mat_y2'), 'n5_mat_y2'),
                                $this->line('Maturity Beyond Year 2', $this->value($results, 'n5_mat_beyond'), 'n5_mat_beyond'),
                                $this->line('Current Ratio Covenant', $this->value($results, 'n5_cov_curr'), 'n5_cov_curr'),
                                $this->line('Debt-to-Equity Covenant', $this->value($results, 'n5_cov_de'), 'n5_cov_de'),
                                $this->line('Margin Covenant', $this->value($results, 'n5_cov_margin'), 'n5_cov_margin'),
                                $this->line('Interest Coverage Covenant', $this->value($results, 'n5_cov_interest'), 'n5_cov_interest'),
                                $this->line('Cash Covenant', $this->value($results, 'n5_cov_cash'), 'n5_cov_cash'),
                                $this->line('Interest Reconciliation', $this->value($results, 'n5_int_recon'), 'n5_int_recon'),
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Note 6 - Commitments and Contingencies',
                    'sections' => [
                        [
                            'title' => 'Commitments',
                            'rows' => [
                                $this->line('Supplier Commitments', $this->value($results, 'n6_supplier'), 'n6_supplier'),
                                $this->line('Purchase Orders FOB', $this->value($results, 'n6_po_fob'), 'n6_po_fob'),
                                $this->line('Lease Commitments', $this->value($results, 'n6_lease'), 'n6_lease'),
                            ],
                        ],
                        [
                            'title' => 'Warranty Roll-Forward',
                            'rows' => [
                                $this->line('Opening Warranty Reserve', $this->value($results, 'n6_war_open'), 'n6_war_open'),
                                $this->line('Warranty Expense', $this->value($results, 'n6_war_exp'), 'n6_war_exp'),
                                $this->line('Warranty Paid', $this->value($results, 'n6_war_paid'), 'n6_war_paid'),
                                $this->line('Closing Warranty Reserve', $this->value($results, 'n6_war_open') + $this->value($results, 'n6_war_exp') - $this->value($results, 'n6_war_paid'), computed: true),
                            ],
                        ],
                        [
                            'title' => 'Service-Level Roll-Forward',
                            'rows' => [
                                $this->line('Opening SL Accrual', $this->value($results, 'n6_sl_open'), 'n6_sl_open'),
                                $this->line('SL Expense', $this->value($results, 'n6_sl_exp'), 'n6_sl_exp'),
                                $this->line('SL Paid', $this->value($results, 'n6_sl_paid'), 'n6_sl_paid'),
                                $this->line('Closing SL Accrual', $this->value($results, 'n6_sl_open') + $this->value($results, 'n6_sl_exp') - $this->value($results, 'n6_sl_paid'), computed: true),
                            ],
                        ],
                        [
                            'title' => 'Excise Roll-Forward',
                            'rows' => [
                                $this->line('Opening Excise Accrual', $this->value($results, 'n6_exc_open'), 'n6_exc_open'),
                                $this->line('Excise Accrued', $this->value($results, 'n6_exc_acc'), 'n6_exc_acc'),
                                $this->line('Excise Paid', $this->value($results, 'n6_exc_paid'), 'n6_exc_paid'),
                                $this->line('Closing Excise Accrual', $this->value($results, 'n6_exc_open') + $this->value($results, 'n6_exc_acc') - $this->value($results, 'n6_exc_paid'), computed: true),
                            ],
                        ],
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
     * @return array{label: string, value: float, key?: string, computed?: bool}
     */
    private function line(string $label, float $value, ?string $key = null, bool $computed = false): array
    {
        $line = [
            'label' => $label,
            'value' => $value,
        ];

        if ($key !== null) {
            $line['key'] = $key;
        }

        if ($computed) {
            $line['computed'] = true;
        }

        return $line;
    }
}
