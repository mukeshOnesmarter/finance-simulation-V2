<?php

namespace App\Support\Analytics;

use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Illuminate\Support\Collection;

class FacultyDecisionImpactBuilder
{
    /**
     * @param  Collection<int, \App\Models\Firm>  $firms
     * @param  Collection<int, \App\Models\FirmQuarterDecision>  $firmQuarterDecisions
     * @param  Collection<int, EngineResult>  $engineResults
     * @return array<string, mixed>
     */
    public function build(CourseQuarter $quarter, Collection $firms, Collection $firmQuarterDecisions, Collection $engineResults): array
    {
        $decisionsByFirm = $firmQuarterDecisions
            ->groupBy('firm_id')
            ->map(fn (Collection $decisions): Collection => $decisions->keyBy('category'));
        $engineResultsByFirm = $engineResults->keyBy('firm_id');

        $rows = $firms
            ->map(fn ($firm): array => $this->firmRow(
                $firm,
                $decisionsByFirm->get($firm->id, collect()),
                $engineResultsByFirm->get($firm->id)
            ))
            ->sortBy('firm_name')
            ->values();

        return [
            'quarter_id' => $quarter->id,
            'summary' => [
                'firm_count' => $firms->count(),
                'result_count' => $engineResults->count(),
                'decision_count' => $firmQuarterDecisions->count(),
                'missing_result_count' => $rows->where('status', 'Missing result')->count(),
                'missing_decision_count' => $rows->where('decision_status', 'No stored decisions')->count(),
            ],
            'firm_rows' => $rows->all(),
        ];
    }

    /**
     * @param  \App\Models\Firm  $firm
     * @param  Collection<string, \App\Models\FirmQuarterDecision>  $decisionsByCategory
     * @return array<string, mixed>
     */
    private function firmRow($firm, Collection $decisionsByCategory, ?EngineResult $engineResult): array
    {
        $decisionSummary = $this->decisionSummary($decisionsByCategory);
        $results = $engineResult?->results ?? [];
        $fieldCount = $engineResult === null ? null : count($results);
        $status = $this->status($engineResult, $fieldCount);
        $outcomes = $this->outcomeSummary($results);

        return [
            'firm_id' => $firm->id,
            'firm_name' => $firm->name,
            'status' => $status,
            'decision_status' => $decisionsByCategory->isEmpty() ? 'No stored decisions' : 'Has decisions',
            'core_decisions' => $decisionSummary,
            'outcomes' => $outcomes,
            'impact_observations' => $this->observations($decisionSummary, $outcomes, $status),
            'links_available' => $engineResult !== null,
        ];
    }

    /**
     * @param  Collection<string, \App\Models\FirmQuarterDecision>  $decisionsByCategory
     * @return array<string, mixed>
     */
    private function decisionSummary(Collection $decisionsByCategory): array
    {
        $pricing = $this->decisions($decisionsByCategory, 'pricing');
        $priceValues = collect(['price_p1_r1', 'price_p1_r2', 'price_p1_r3', 'price_p2_r1', 'price_p2_r2', 'price_p2_r3'])
            ->map(fn (string $key) => $this->nullableFloat($pricing, $key))
            ->filter(fn ($value) => $value !== null)
            ->values();

        $production = $this->decisions($decisionsByCategory, 'production');
        $sourcing = $this->decisions($decisionsByCategory, 'sourcing');
        $quality = $this->decisions($decisionsByCategory, 'quality');
        $logistics = $this->decisions($decisionsByCategory, 'logistics');
        $marketing = $this->decisions($decisionsByCategory, 'marketing');
        $notes = $this->decisions($decisionsByCategory, 'notes_elections');

        return [
            'pricing' => [
                'average_price' => $priceValues->isEmpty() ? null : (float) $priceValues->avg(),
                'price_p1_r1' => $this->nullableFloat($pricing, 'price_p1_r1'),
                'price_p2_r1' => $this->nullableFloat($pricing, 'price_p2_r1'),
            ],
            'production' => [
                'p1_production' => $this->nullableFloat($production, 'p1_production'),
                'p2_production' => $this->nullableFloat($production, 'p2_production'),
                'shifts' => $this->nullable($production, 'shifts'),
                'postponed_flag' => $this->nullable($production, 'postponed_flag'),
            ],
            'sourcing' => [
                'primary_supplier' => $this->nullable($sourcing, 'primary_supplier'),
                'secondary_supplier' => $this->nullable($sourcing, 'secondary_supplier'),
                'primary_alloc' => $this->nullableFloat($sourcing, 'primary_alloc'),
            ],
            'quality' => [
                'inspection_level' => $this->nullable($quality, 'inspection_level'),
            ],
            'logistics' => [
                'logistics_mode' => $this->nullable($logistics, 'logistics_mode'),
            ],
            'marketing' => [
                'marketing_budget_pct' => $this->nullableFloat($marketing, 'marketing_budget_pct'),
            ],
            'notes_elections' => [
                'inventory_method' => $this->nullable($notes, 'inv_method'),
                'sl_class' => $this->nullable($notes, 'sl_class'),
                'warranty_rate' => $this->nullableFloat($notes, 'warranty_rate'),
                'depr_method' => $this->nullable($notes, 'depr_method'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $results
     * @return array<string, float>
     */
    private function outcomeSummary(array $results): array
    {
        $netRevenue = $this->netRevenue($results);
        $grossProfit = $netRevenue - $this->totalCogs($results);
        $operatingIncome = $grossProfit - $this->totalOperatingExpenses($results);
        $netIncome = $operatingIncome
            - $this->value($results, 'is_interest')
            - $this->value($results, 'is_other')
            - $this->value($results, 'is_tax');

        return [
            'net_revenue' => $netRevenue,
            'gross_profit' => $grossProfit,
            'operating_income' => $operatingIncome,
            'net_income' => $netIncome,
            'cash' => $this->value($results, 'bs_cash'),
            'debt' => $this->value($results, 'n5_balance'),
            'operating_cash_flow' => $this->operatingCashFlow($results),
            'warranty_expense' => $this->value($results, 'is_warranty'),
            'service_level_penalties' => $this->value($results, 'is_sl_penalties'),
            'freight' => $this->value($results, 'is_freight'),
            'inspection_cost' => $this->value($results, 'is_inspection'),
            'inventory' => $this->value($results, 'bs_inventory'),
            'ending_inventory' => $this->value($results, 'is_end_inv'),
            'lifo_adjustment' => $this->value($results, 'is_lifo_adj'),
            'lifo_change' => $this->value($results, 'n3_lifo_chg'),
        ];
    }

    /**
     * @param  array<string, mixed>  $decisions
     * @param  array<string, float>  $outcomes
     * @return array<int, string>
     */
    private function observations(array $decisions, array $outcomes, string $status): array
    {
        $observations = [];

        if ($status === 'Missing result') {
            $observations[] = 'Insufficient result data is available for outcome review.';
        }

        if (strtoupper((string) ($decisions['logistics']['logistics_mode'] ?? '')) === 'AIR' && $outcomes['freight'] > 0) {
            $observations[] = 'Air logistics selected; freight cost is visible in operating expenses.';
        }

        if (strtoupper((string) ($decisions['quality']['inspection_level'] ?? '')) === 'FULL' && $outcomes['inspection_cost'] > 0) {
            $observations[] = 'Full inspection selected; inspection cost is reflected in operating expenses.';
        }

        if (($decisions['notes_elections']['warranty_rate'] ?? 0) > 0 && $outcomes['warranty_expense'] > 0) {
            $observations[] = 'Warranty election contributes to warranty expense.';
        }

        if (strtoupper((string) ($decisions['production']['postponed_flag'] ?? '')) === 'YES') {
            $observations[] = 'Postponement election may affect excise duty and logistics timing.';
        }

        if ($decisions['sourcing']['primary_supplier'] ?? null) {
            $observations[] = 'Primary supplier selection affects raw material cost and defect assumptions.';
        }

        if (($decisions['marketing']['marketing_budget_pct'] ?? 0) > 0) {
            $observations[] = 'Marketing budget election contributes to marketing expense.';
        }

        if (
            strtoupper((string) ($decisions['notes_elections']['inventory_method'] ?? '')) === 'LIFO'
            && ($this->nonZero($outcomes, 'lifo_adjustment') || $this->nonZero($outcomes, 'lifo_change'))
        ) {
            $observations[] = 'LIFO election affects inventory and COGS presentation.';
        }

        return $observations;
    }

    /**
     * @param  Collection<string, \App\Models\FirmQuarterDecision>  $decisionsByCategory
     * @return array<string, mixed>
     */
    private function decisions(Collection $decisionsByCategory, string $category): array
    {
        return $decisionsByCategory->get($category)?->decisions ?? [];
    }

    private function status(?EngineResult $engineResult, ?int $fieldCount): string
    {
        return match (true) {
            $engineResult === null => 'Missing result',
            $fieldCount !== count(ManufacturingCFEngine::FIELD_KEYS) => 'Invalid result field count',
            default => 'Complete',
        };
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

    /**
     * @param  array<string, mixed>  $values
     */
    private function nullable(array $values, string $key): mixed
    {
        return array_key_exists($key, $values) && $values[$key] !== '' ? $values[$key] : null;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function nullableFloat(array $values, string $key): ?float
    {
        return array_key_exists($key, $values) && is_numeric($values[$key]) ? (float) $values[$key] : null;
    }

    /**
     * @param  array<string, mixed>  $results
     */
    private function value(array $results, string $key): float
    {
        return (float) ($results[$key] ?? 0.0);
    }

    /**
     * @param  array<string, float>  $values
     */
    private function nonZero(array $values, string $key): bool
    {
        return abs((float) ($values[$key] ?? 0.0)) > 0.00001;
    }
}
