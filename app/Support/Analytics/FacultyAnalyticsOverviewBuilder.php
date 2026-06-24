<?php

namespace App\Support\Analytics;

use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Illuminate\Support\Collection;

class FacultyAnalyticsOverviewBuilder
{
    /**
     * @param  Collection<int, \App\Models\Firm>  $firms
     * @param  Collection<int, EngineResult>  $engineResults
     * @return array<string, mixed>
     */
    public function build(CourseQuarter $quarter, Collection $firms, Collection $engineResults): array
    {
        $engineResultsByFirm = $engineResults->keyBy('firm_id');

        $rows = $firms
            ->map(fn ($firm): array => $this->firmRow($firm, $engineResultsByFirm->get($firm->id)))
            ->sortByDesc('net_income')
            ->values();

        $completeRows = $rows->where('status', 'Complete')->values();

        return [
            'quarter_id' => $quarter->id,
            'summary' => [
                'firm_count' => $firms->count(),
                'result_count' => $engineResults->count(),
                'missing_result_count' => $rows->where('status', 'Missing')->count(),
                'invalid_result_count' => $rows->where('status', 'Invalid field count')->count(),
                'complete_result_count' => $rows->where('status', 'Complete')->count(),
            ],
            'top_performers' => [
                'top_net_income' => $this->topPerformer($completeRows, 'net_income'),
                'top_net_revenue' => $this->topPerformer($completeRows, 'net_revenue'),
                'top_cash' => $this->topPerformer($completeRows, 'cash'),
                'top_operating_margin' => $this->topPerformer($completeRows, 'operating_margin'),
                'highest_debt' => $this->topPerformer($completeRows, 'debt'),
            ],
            'aggregates' => [
                'total_net_revenue' => $completeRows->sum('net_revenue'),
                'total_net_income' => $completeRows->sum('net_income'),
                'total_cash' => $completeRows->sum('cash'),
                'total_debt' => $completeRows->sum('debt'),
                'average_net_margin' => $completeRows->avg('net_margin') ?? 0.0,
                'average_operating_margin' => $completeRows->avg('operating_margin') ?? 0.0,
            ],
            'firm_rows' => $rows->all(),
        ];
    }

    /**
     * @param  \App\Models\Firm  $firm
     * @return array<string, mixed>
     */
    private function firmRow($firm, ?EngineResult $engineResult): array
    {
        $results = $engineResult?->results ?? [];
        $fieldCount = $engineResult === null ? null : count($results);
        $netRevenue = $this->netRevenue($results);
        $totalCogs = $this->totalCogs($results);
        $grossProfit = $netRevenue - $totalCogs;
        $totalOperatingExpenses = $this->totalOperatingExpenses($results);
        $operatingIncome = $grossProfit - $totalOperatingExpenses;
        $netIncome = $operatingIncome
            - $this->value($results, 'is_interest')
            - $this->value($results, 'is_other')
            - $this->value($results, 'is_tax');

        return [
            'firm_id' => $firm->id,
            'firm_name' => $firm->name,
            'status' => $this->status($engineResult, $fieldCount),
            'net_revenue' => $netRevenue,
            'gross_profit' => $grossProfit,
            'operating_income' => $operatingIncome,
            'net_income' => $netIncome,
            'gross_margin' => $this->margin($grossProfit, $netRevenue),
            'operating_margin' => $this->margin($operatingIncome, $netRevenue),
            'net_margin' => $this->margin($netIncome, $netRevenue),
            'cash' => $this->value($results, 'bs_cash'),
            'debt' => $this->value($results, 'n5_balance'),
            'current_ratio' => $this->value($results, 'n5_cov_curr'),
            'debt_to_equity' => $this->value($results, 'n5_cov_de'),
            'operating_cash_flow' => $this->operatingCashFlow($results),
            'links_available' => $engineResult !== null,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{firm_id: string|null, firm_name: string|null, value: float|null}
     */
    private function topPerformer(Collection $rows, string $metric): array
    {
        $row = $rows->sortByDesc($metric)->first();

        return [
            'firm_id' => $row['firm_id'] ?? null,
            'firm_name' => $row['firm_name'] ?? null,
            'value' => isset($row[$metric]) ? (float) $row[$metric] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $results
     */
    private function netRevenue(array $results): float
    {
        return $this->value($results, 'is_p1_rev')
            + $this->value($results, 'is_p2_rev')
            - $this->value($results, 'is_returns')
            - $this->value($results, 'is_rebates');
    }

    /**
     * @param  array<string, mixed>  $results
     */
    private function totalCogs(array $results): float
    {
        return $this->value($results, 'is_raw_mat')
            + $this->value($results, 'is_labor')
            + $this->value($results, 'is_overhead')
            - $this->value($results, 'is_end_inv')
            + $this->value($results, 'is_lifo_adj')
            + $this->value($results, 'is_carry');
    }

    /**
     * @param  array<string, mixed>  $results
     */
    private function totalOperatingExpenses(array $results): float
    {
        return $this->value($results, 'is_marketing')
            + $this->value($results, 'is_freight')
            + $this->value($results, 'is_sl_penalties')
            + $this->value($results, 'is_excise')
            + $this->value($results, 'is_inspection')
            + $this->value($results, 'is_admin')
            + $this->value($results, 'is_warranty');
    }

    /**
     * @param  array<string, mixed>  $results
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
     * @param  array<string, mixed>  $results
     */
    private function value(array $results, string $key): float
    {
        return (float) ($results[$key] ?? 0.0);
    }
}
