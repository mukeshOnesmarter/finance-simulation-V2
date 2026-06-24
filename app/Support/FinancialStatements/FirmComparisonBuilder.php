<?php

namespace App\Support\FinancialStatements;

use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Illuminate\Support\Collection;

class FirmComparisonBuilder
{
    /**
     * @param Collection<int, \App\Models\Firm> $firms
     * @param Collection<int, EngineResult> $engineResults
     * @return array{rows: array<int, array<string, mixed>>}
     */
    public function build(CourseQuarter $quarter, Collection $firms, Collection $engineResults): array
    {
        $engineResultsByFirm = $engineResults->keyBy('firm_id');

        $rows = $firms
            ->map(function ($firm) use ($engineResultsByFirm): array {
                $engineResult = $engineResultsByFirm->get($firm->id);
                $results = $engineResult?->results ?? [];
                $fieldCount = $engineResult === null ? null : count($results);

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
                $netIncome = $operatingIncome
                    - $this->value($results, 'is_interest')
                    - $this->value($results, 'is_other')
                    - $this->value($results, 'is_tax');

                return [
                    'firm' => $firm,
                    'engineResult' => $engineResult,
                    'fieldCount' => $fieldCount,
                    'status' => $this->status($engineResult, $fieldCount),
                    'grossRevenue' => $grossRevenue,
                    'netRevenue' => $netRevenue,
                    'totalCogs' => $totalCogs,
                    'grossProfit' => $grossProfit,
                    'grossMargin' => $this->margin($grossProfit, $netRevenue),
                    'totalOperatingExpenses' => $totalOperatingExpenses,
                    'operatingIncome' => $operatingIncome,
                    'operatingMargin' => $this->margin($operatingIncome, $netRevenue),
                    'netIncome' => $netIncome,
                    'netMargin' => $this->margin($netIncome, $netRevenue),
                    'cash' => $this->value($results, 'bs_cash'),
                    'debt' => $this->value($results, 'n5_balance'),
                    'currentRatio' => $this->value($results, 'n5_cov_curr'),
                    'debtToEquity' => $this->value($results, 'n5_cov_de'),
                    'operatingCashFlow' => $this->operatingCashFlow($results),
                    'endingCash' => $this->value($results, 'bs_cash'),
                ];
            })
            ->sortByDesc('netIncome')
            ->values()
            ->all();

        return ['rows' => $rows];
    }

    /**
     * @param array<string, mixed> $results
     */
    private function operatingCashFlow(array $results): float
    {
        return $this->value($results, 'cf_net_income')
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
    }

    private function status(?EngineResult $engineResult, ?int $fieldCount): string
    {
        return match (true) {
            $engineResult === null => 'Missing',
            $fieldCount !== count(ManufacturingCFEngine::FIELD_KEYS) => 'Invalid field count',
            default => 'Complete',
        };
    }

    private function margin(float $value, float $netRevenue): float
    {
        return $netRevenue > 0 ? $value / $netRevenue : 0.0;
    }

    /**
     * @param array<string, mixed> $results
     */
    private function value(array $results, string $key): float
    {
        return (float) ($results[$key] ?? 0.0);
    }
}
