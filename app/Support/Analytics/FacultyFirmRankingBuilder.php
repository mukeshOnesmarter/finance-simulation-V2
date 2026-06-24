<?php

namespace App\Support\Analytics;

use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Illuminate\Support\Collection;

class FacultyFirmRankingBuilder
{
    public const SUPPORTED_METRICS = [
        'net_income' => 'Net Income',
        'net_revenue' => 'Net Revenue',
        'gross_profit' => 'Gross Profit',
        'operating_income' => 'Operating Income',
        'gross_margin' => 'Gross Margin %',
        'operating_margin' => 'Operating Margin %',
        'net_margin' => 'Net Margin %',
        'cash' => 'Cash',
        'debt' => 'Debt',
        'current_ratio' => 'Current Ratio',
        'debt_to_equity' => 'Debt-to-Equity',
        'operating_cash_flow' => 'Operating Cash Flow',
    ];

    /**
     * @param  Collection<int, \App\Models\Firm>  $firms
     * @param  Collection<int, EngineResult>  $engineResults
     * @return array<string, mixed>
     */
    public function build(CourseQuarter $quarter, Collection $firms, Collection $engineResults, string $metric): array
    {
        $selectedMetric = array_key_exists($metric, self::SUPPORTED_METRICS) ? $metric : 'net_income';
        $engineResultsByFirm = $engineResults->keyBy('firm_id');

        $baseRows = $firms
            ->map(fn ($firm): array => $this->baseRow($firm, $engineResultsByFirm->get($firm->id), $selectedMetric));

        $completeRows = $baseRows
            ->where('status', 'Complete')
            ->sort(function (array $left, array $right) use ($selectedMetric): int {
                $metricComparison = $right[$selectedMetric] <=> $left[$selectedMetric];

                return $metricComparison !== 0
                    ? $metricComparison
                    : strcmp($left['firm_name'], $right['firm_name']);
            })
            ->values()
            ->map(function (array $row, int $index): array {
                $row['rank'] = $index + 1;

                return $row;
            });

        $nonRankedRows = $baseRows
            ->reject(fn (array $row): bool => $row['status'] === 'Complete')
            ->sortBy([
                ['status', 'asc'],
                ['firm_name', 'asc'],
            ])
            ->values();

        $rows = $completeRows
            ->concat($nonRankedRows)
            ->values()
            ->all();

        return [
            'metric' => $selectedMetric,
            'metric_label' => self::SUPPORTED_METRICS[$selectedMetric],
            'rows' => $rows,
            'summary' => [
                'firm_count' => $firms->count(),
                'ranked_count' => $completeRows->count(),
                'missing_count' => $baseRows->where('status', 'Missing')->count(),
                'invalid_count' => $baseRows->where('status', 'Invalid field count')->count(),
            ],
            'supported_metrics' => self::SUPPORTED_METRICS,
        ];
    }

    /**
     * @param  \App\Models\Firm  $firm
     * @return array<string, mixed>
     */
    private function baseRow($firm, ?EngineResult $engineResult, string $metric): array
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

        $row = [
            'rank' => null,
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

        $row['metric_value'] = $row['status'] === 'Complete' ? (float) $row[$metric] : null;

        return $row;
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
