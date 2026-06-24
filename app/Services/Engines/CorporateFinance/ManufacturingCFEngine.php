<?php

namespace App\Services\Engines\CorporateFinance;

use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\User;
use InvalidArgumentException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ManufacturingCFEngine
{
    public const FIELD_KEYS = [
        // Income statement (21 fields)
        'is_p1_rev', 'is_p2_rev', 'is_returns', 'is_rebates', 'is_raw_mat',
        'is_labor', 'is_overhead', 'is_end_inv', 'is_lifo_adj', 'is_carry',
        'is_marketing', 'is_freight', 'is_sl_penalties', 'is_excise',
        'is_inspection', 'is_admin', 'is_warranty', 'is_interest',
        'is_disposal', 'is_other', 'is_tax',

        // Balance sheet (22 fields)
        'bs_cash', 'bs_ar', 'bs_inventory', 'bs_prepaid', 'bs_ppe_gross',
        'bs_accum_depr', 'bs_rou', 'bs_tech_net', 'bs_ap', 'bs_wages',
        'bs_mkt', 'bs_warranty_res', 'bs_sl_accrual', 'bs_excise',
        'bs_curr_ltd', 'bs_def_rev', 'bs_ltd', 'bs_lease', 'bs_dtl',
        'bs_common', 'bs_retained', 'bs_curr_ni',

        // Cash flow statement (23 fields)
        'cf_net_income', 'cf_depr', 'cf_rou', 'cf_lifo', 'cf_ar_chg',
        'cf_inv_chg', 'cf_prepaid_chg', 'cf_ap_chg', 'cf_accrued_chg',
        'cf_warranty_chg', 'cf_def_rev_chg', 'cf_excise_chg', 'cf_capex_mfg',
        'cf_capex_tech', 'cf_capex_dc', 'cf_disposal', 'cf_borrow_proc',
        'cf_borrow_repay', 'cf_lease_pmt', 'cf_equity', 'cf_beg_cash',
        'cf_cash_interest', 'cf_cash_tax',

        // Note 2 - Revenue disaggregation and rebates (9 fields)
        'n2_r1_p1', 'n2_r1_p2', 'n2_r2_p1', 'n2_r2_p2', 'n2_r3_p1', 'n2_r3_p2',
        'n2_rebate_open', 'n2_rebate_added', 'n2_rebate_paid',

        // Note 3 - Inventory (7 fields)
        'n3_raw_mat', 'n3_wip', 'n3_fg', 'n3_in_transit', 'n3_lifo_res',
        'n3_lifo_chg', 'n3_overhead',

        // Note 4 - PP&E (14 fields)
        'n4_mfg_gross', 'n4_mfg_depr', 'n4_mfg_net', 'n4_tech_gross',
        'n4_tech_depr', 'n4_tech_net', 'n4_dc_gross', 'n4_dc_depr', 'n4_dc_net',
        'n4_cwip', 'n4_disposal_nbv', 'n4_disposal_proc', 'n4_disposal_gain',
        'n4_util_rate',

        // Note 5 - Debt and covenants (14 fields)
        'n5_balance', 'n5_rate', 'n5_limit', 'n5_auto_draw', 'n5_draw_rate',
        'n5_mat_y1', 'n5_mat_y2', 'n5_mat_beyond', 'n5_cov_curr', 'n5_cov_de',
        'n5_cov_margin', 'n5_cov_interest', 'n5_cov_cash', 'n5_int_recon',

        // Note 6 - Commitments and contingencies (15 fields)
        'n6_supplier', 'n6_po_fob', 'n6_lease', 'n6_war_open', 'n6_war_exp',
        'n6_war_paid', 'n6_war_close', 'n6_sl_open', 'n6_sl_exp', 'n6_sl_paid',
        'n6_sl_close', 'n6_exc_open', 'n6_exc_acc', 'n6_exc_paid',
        'n6_exc_close',
    ];

    /**
     * Calculate engine results for all firms in a quarter.
     *
     * Returns a map of firm_id (UUID string) to a 125-field result array.
     * Task 81 computes demand and revenue fields. Later tasks add the
     * remaining calculation phases.
     *
     * All monetary amounts in the result are POSITIVE MAGNITUDES.
     * Contra-accounts (returns, ending inventory, accumulated depreciation,
     * interest, tax, capex, debt repayment) are stored as positive numbers.
     * The engine handles signs internally when computing totals; consumers of
     * the results JSONB do not need sign-convention knowledge.
     *
     * @return array<string, array<string, float>>
     */
    public function calculate(CourseQuarter $quarter): array
    {
        $results = [];
        $quarter->loadMissing('course.firms');

        foreach ($quarter->course->firms as $firm) {
            $inputs = $this->loadFirmInputs($quarter, $firm);

            $context = [
                'inputs' => $inputs,
                'computed' => [],
            ];

            $partialDemandRevenue = $this->calculateDemandAndRevenue($context);
            $partialCogsInventory = $this->calculateCogsAndInventory($context);
            $partialOpExWarranty = $this->calculateOperatingExpensesAndWarranty($context);
            $partialBelowTheLine = $this->calculateBelowTheLine($context);
            $partialBalanceSheetPpe = $this->calculateBalanceSheetAndPpe($context);
            $partialCashFlowDebt = $this->calculateCashFlowAndDebtDetails($context);

            $results[$firm->id] = $this->normalizeResult(array_merge(
                $partialDemandRevenue,
                $partialCogsInventory,
                $partialOpExWarranty,
                $partialBelowTheLine,
                $partialBalanceSheetPpe,
                $partialCashFlowDebt,
            ));
        }

        return $results;
    }

    /**
     * Persist calculated results as EngineResult records.
     *
     * Uses updateOrCreate to handle re-runs idempotently. If a quarter is
     * recalculated (faculty re-closes after correction), existing rows update
     * rather than the unique constraint throwing.
     *
     * @param  array<string, array<string, float>>  $results
     * @return Collection<int, EngineResult>
     */
    public function persistEngineResults(
        CourseQuarter $quarter,
        array $results,
        ?User $generatedBy = null
    ): Collection {
        return DB::transaction(function () use ($quarter, $results, $generatedBy): Collection {
            $persisted = collect();

            foreach ($results as $firmId => $fields) {
                $persisted->push(EngineResult::query()->updateOrCreate(
                    [
                        'course_quarter_id' => $quarter->id,
                        'firm_id' => $firmId,
                    ],
                    [
                        'results' => $fields,
                        'generated_at' => now(),
                        'generated_by_user_id' => $generatedBy?->id,
                    ],
                ));
            }

            return $persisted;
        });
    }

    /**
     * Build a zero-valued result array containing all 125 fields.
     *
     * Used by calculate() in the skeleton implementation. Tasks 81-86 will
     * remove this helper as real calculation replaces it phase by phase.
     *
     * @return array<string, float>
     */
    private function zeroResult(): array
    {
        return array_fill_keys(self::FIELD_KEYS, 0.0);
    }

    /**
     * @param  array<string, mixed>  $partial
     * @return array<string, float>
     */
    private function normalizeResult(array $partial): array
    {
        foreach (array_keys($partial) as $key) {
            if (! in_array($key, self::FIELD_KEYS, true)) {
                throw new InvalidArgumentException("Unknown engine result field: {$key}");
            }
        }

        $result = $this->zeroResult();

        foreach (self::FIELD_KEYS as $key) {
            if (array_key_exists($key, $partial)) {
                $result[$key] = (float) $partial[$key];
            }
        }

        return $result;
    }

    /**
     * Load decision defaults, firm overrides, and scenario parameters.
     *
     * @return array{
     *     decisions: array<string, array<string, mixed>>,
     *     parameters: array<string, mixed>
     * }
     */
    private function loadFirmInputs(CourseQuarter $quarter, Firm $firm): array
    {
        $quarter->loadMissing('course.scenario.parameters', 'course.scenario.decisionCategories');

        $parameters = $quarter->course->scenario->parameters
            ->mapWithKeys(fn ($parameter): array => [
                $parameter->parameter_key => $parameter->parameter_value['value'] ?? null,
            ])
            ->all();

        $categories = $quarter->course->scenario->decisionCategories
            ->whereIn('code', [
                'forecasting',
                'pricing',
                'production',
                'sourcing',
                'marketing',
                'quality',
                'logistics',
                'notes_elections',
            ])
            ->keyBy('code');

        $storedDecisions = FirmQuarterDecision::query()
            ->where('course_quarter_id', $quarter->id)
            ->where('firm_id', $firm->id)
            ->get()
            ->keyBy('category');

        $decisions = [];

        foreach (['forecasting', 'pricing', 'production', 'sourcing', 'marketing', 'quality', 'logistics', 'notes_elections'] as $categoryCode) {
            $defaults = [];

            foreach (($categories->get($categoryCode)?->input_fields['fields'] ?? []) as $field) {
                $key = $field['key'] ?? null;

                if (! is_string($key) || $key === '') {
                    continue;
                }

                if (array_key_exists('default_from_parameter', $field)) {
                    $parameterKey = (string) $field['default_from_parameter'];
                    $defaults[$key] = $this->requiredParameter($parameters, $parameterKey);
                    continue;
                }

                $defaults[$key] = $field['default'] ?? null;
            }

            $decisions[$categoryCode] = array_merge(
                $defaults,
                $storedDecisions->get($categoryCode)?->decisions ?? [],
            );
        }

        return [
            'decisions' => $decisions,
            'parameters' => $parameters,
        ];
    }

    /**
     * @param  array{
     *     inputs: array{decisions: array<string, array<string, mixed>>, parameters: array<string, mixed>},
     *     computed: array<string, mixed>
     * }  $context
     * @return array<string, float>
     */
    private function calculateDemandAndRevenue(array &$context): array
    {
        $inputs = $context['inputs'];
        $decisions = $inputs['decisions'];
        $parameters = $inputs['parameters'];

        $p1BasePrice = $this->requiredNumber($parameters, 'p1_base_price');
        $p2BasePrice = $this->requiredNumber($parameters, 'p2_base_price');
        $elasticity = $this->requiredNumber($parameters, 'price_elasticity');

        $p1Demand = [
            'r1' => $this->elasticDemand($this->number($decisions['forecasting'] ?? [], 'forecast_p1_r1'), $this->number($decisions['pricing'] ?? [], 'price_p1_r1'), $p1BasePrice, $elasticity),
            'r2' => $this->elasticDemand($this->number($decisions['forecasting'] ?? [], 'forecast_p1_r2'), $this->number($decisions['pricing'] ?? [], 'price_p1_r2'), $p1BasePrice, $elasticity),
            'r3' => $this->elasticDemand($this->number($decisions['forecasting'] ?? [], 'forecast_p1_r3'), $this->number($decisions['pricing'] ?? [], 'price_p1_r3'), $p1BasePrice, $elasticity),
        ];
        $p2Demand = [
            'r1' => $this->elasticDemand($this->number($decisions['forecasting'] ?? [], 'forecast_p2_r1'), $this->number($decisions['pricing'] ?? [], 'price_p2_r1'), $p2BasePrice, $elasticity),
            'r2' => $this->elasticDemand($this->number($decisions['forecasting'] ?? [], 'forecast_p2_r2'), $this->number($decisions['pricing'] ?? [], 'price_p2_r2'), $p2BasePrice, $elasticity),
            'r3' => $this->elasticDemand($this->number($decisions['forecasting'] ?? [], 'forecast_p2_r3'), $this->number($decisions['pricing'] ?? [], 'price_p2_r3'), $p2BasePrice, $elasticity),
        ];

        $totalP1Demand = array_sum($p1Demand);
        $totalP2Demand = array_sum($p2Demand);
        $p1Production = $this->number($decisions['production'] ?? [], 'p1_production');
        $p2Production = $this->number($decisions['production'] ?? [], 'p2_production');
        $p1Sold = min($totalP1Demand, $this->number($decisions['production'] ?? [], 'p1_production'));
        $p2Sold = min($totalP2Demand, $this->number($decisions['production'] ?? [], 'p2_production'));

        $p1RegionalSold = $this->allocateRegionalSold($p1Demand, $p1Sold);
        $p2RegionalSold = $this->allocateRegionalSold($p2Demand, $p2Sold);

        $n2R1P1 = $p1RegionalSold['r1'] * $this->number($decisions['pricing'] ?? [], 'price_p1_r1');
        $n2R2P1 = $p1RegionalSold['r2'] * $this->number($decisions['pricing'] ?? [], 'price_p1_r2');
        $n2R3P1 = $p1RegionalSold['r3'] * $this->number($decisions['pricing'] ?? [], 'price_p1_r3');
        $n2R1P2 = $p2RegionalSold['r1'] * $this->number($decisions['pricing'] ?? [], 'price_p2_r1');
        $n2R2P2 = $p2RegionalSold['r2'] * $this->number($decisions['pricing'] ?? [], 'price_p2_r2');
        $n2R3P2 = $p2RegionalSold['r3'] * $this->number($decisions['pricing'] ?? [], 'price_p2_r3');

        $isP1Rev = $n2R1P1 + $n2R2P1 + $n2R3P1;
        $isP2Rev = $n2R1P2 + $n2R2P2 + $n2R3P2;
        $grossRevenue = $isP1Rev + $isP2Rev;

        $inspectionLevel = strtolower((string) ($decisions['quality']['inspection_level'] ?? ''));
        $primarySupplier = strtolower((string) ($decisions['sourcing']['primary_supplier'] ?? ''));
        $catchRate = $this->requiredNumber($parameters, "inspection_{$inspectionLevel}_catch_rate");
        $defectRate = $this->requiredNumber($parameters, "supplier_{$primarySupplier}_defect_rate");
        $escapedDefectRate = $defectRate * (1 - $catchRate);

        $totalUnitsSold = $p1Sold + $p2Sold;
        $defectiveUnits = round($totalUnitsSold * $escapedDefectRate);
        $avgPrice = $totalUnitsSold > 0 ? $grossRevenue / $totalUnitsSold : 0.0;
        $returns = $defectiveUnits * $avgPrice * $this->requiredNumber($parameters, 'returns_rate_on_defects');
        $rebates = $grossRevenue * $this->requiredNumber($parameters, 'rebate_rate');

        $context['computed'] = array_merge($context['computed'], [
            'p1_sold' => (float) $p1Sold,
            'p2_sold' => (float) $p2Sold,
            'p1_unsold' => (float) max(0, $p1Production - $p1Sold),
            'p2_unsold' => (float) max(0, $p2Production - $p2Sold),
            'total_units_sold' => (float) $totalUnitsSold,
            'total_production' => (float) ($p1Production + $p2Production),
            'is_p1_rev' => (float) $isP1Rev,
            'is_p2_rev' => (float) $isP2Rev,
            'is_returns' => (float) $returns,
            'is_rebates' => (float) $rebates,
            'n2_r1_p1' => (float) $n2R1P1,
            'n2_r1_p2' => (float) $n2R1P2,
            'n2_r2_p1' => (float) $n2R2P1,
            'n2_r2_p2' => (float) $n2R2P2,
            'n2_r3_p1' => (float) $n2R3P1,
            'n2_r3_p2' => (float) $n2R3P2,
            'n2_rebate_added' => (float) $rebates,
        ]);

        return [
            'is_p1_rev' => (float) $isP1Rev,
            'is_p2_rev' => (float) $isP2Rev,
            'is_returns' => (float) $returns,
            'is_rebates' => (float) $rebates,
            'n2_r1_p1' => (float) $n2R1P1,
            'n2_r1_p2' => (float) $n2R1P2,
            'n2_r2_p1' => (float) $n2R2P1,
            'n2_r2_p2' => (float) $n2R2P2,
            'n2_r3_p1' => (float) $n2R3P1,
            'n2_r3_p2' => (float) $n2R3P2,
            'n2_rebate_added' => (float) $rebates,
        ];
    }

    /**
     * @param  array{
     *     inputs: array{decisions: array<string, array<string, mixed>>, parameters: array<string, mixed>},
     *     computed: array<string, mixed>
     * }  $context
     * @return array<string, float>
     */
    private function calculateCogsAndInventory(array &$context): array
    {
        $inputs = $context['inputs'];
        $computed = $context['computed'];
        $decisions = $inputs['decisions'];
        $parameters = $inputs['parameters'];

        $production = $decisions['production'] ?? [];
        $sourcing = $decisions['sourcing'] ?? [];
        $notes = $decisions['notes_elections'] ?? [];

        $p1Production = $this->number($production, 'p1_production');
        $p2Production = $this->number($production, 'p2_production');
        $totalProduction = $p1Production + $p2Production;

        $primarySupplier = strtoupper((string) ($sourcing['primary_supplier'] ?? ''));
        $secondarySupplier = strtoupper((string) ($sourcing['secondary_supplier'] ?? 'NONE'));
        $primaryCost = $this->requiredNumber($parameters, $this->supplierParameterKey($primarySupplier, 'cost'));
        $primaryAlloc = $this->number($sourcing, 'primary_alloc');

        if ($secondarySupplier !== 'NONE') {
            $secondaryCost = $this->requiredNumber($parameters, $this->supplierParameterKey($secondarySupplier, 'cost'));
            $secondaryAlloc = 1 - $primaryAlloc;
            $blendedCost = ($primaryCost * $primaryAlloc) + ($secondaryCost * $secondaryAlloc);
        } else {
            // Apps Script treats NONE as 100% primary, ignoring primary_alloc for golden-run parity.
            $blendedCost = $primaryCost;
        }

        $rawMaterials = $totalProduction * $blendedCost;

        $shifts = $this->number($production, 'shifts');
        $overtimeMultiplier = ((int) $shifts === 3)
            ? 1 + $this->requiredNumber($parameters, 'overtime_premium')
            : 1.0;
        $baseLaborPerUnit = $this->requiredNumber($parameters, 'base_labor_per_unit');
        $labor = $totalProduction * $baseLaborPerUnit * $overtimeMultiplier;

        $overheadRate = $this->number($notes, 'overhead_rate');
        $overhead = $this->requiredNumber($parameters, 'fixed_overhead_per_period') * $overheadRate;

        $totalEndingUnits = $this->number($computed, 'p1_unsold') + $this->number($computed, 'p2_unsold');
        $fixedOverheadPerUnit = $this->requiredNumber($parameters, 'fixed_overhead_per_period') / max($totalProduction, 1);
        $unitCost = $blendedCost + ($baseLaborPerUnit * $overtimeMultiplier) + $fixedOverheadPerUnit;
        $endingInventory = $totalEndingUnits * $unitCost;

        $inventoryMethod = (string) ($notes['inv_method'] ?? '');
        $costIncreaseThisPeriod = $blendedCost * $this->requiredNumber($parameters, 'inflation_rate');
        $lifoAdjustment = $inventoryMethod === 'LIFO'
            ? $totalEndingUnits * $costIncreaseThisPeriod
            : 0.0;

        $carryingCosts = $endingInventory * $this->requiredNumber($parameters, 'carrying_cost_rate');
        $capitalizedCarrying = (string) ($notes['carry_cost_treat'] ?? '') === 'Product Cost (Capitalize)'
            ? $carryingCosts
            : 0.0;
        $carryingExpense = $capitalizedCarrying > 0 ? 0.0 : $carryingCosts;

        $rawMatInventory = $totalEndingUnits > 0
            ? $totalEndingUnits * $blendedCost * $this->requiredNumber($parameters, 'inventory_raw_mat_ratio')
            : 0.0;
        $wipInventory = (string) ($production['postponed_flag'] ?? '') === 'YES'
            ? $totalEndingUnits * $unitCost * $this->requiredNumber($parameters, 'inventory_wip_ratio')
            : 0.0;
        $finishedGoods = max(0, $endingInventory - $wipInventory - $rawMatInventory);
        $inTransit = (string) ($notes['proc_terms'] ?? '') === 'FOB Shipping Point'
            ? $blendedCost * $totalProduction * $this->requiredNumber($parameters, 'inventory_in_transit_ratio')
            : 0.0;

        $totalCogs = $rawMaterials + $labor + $overhead - $endingInventory + $lifoAdjustment + $carryingExpense;
        $grossProfit = $this->number($computed, 'is_p1_rev')
            + $this->number($computed, 'is_p2_rev')
            - $this->number($computed, 'is_returns')
            - $this->number($computed, 'is_rebates')
            - $totalCogs;

        $context['computed'] = array_merge($context['computed'], [
            'total_production' => (float) $totalProduction,
            'blended_cost' => (float) $blendedCost,
            'overtime_multiplier' => (float) $overtimeMultiplier,
            'unit_cost' => (float) $unitCost,
            'total_ending_units' => (float) $totalEndingUnits,
            'ending_inventory' => (float) $endingInventory,
            'capitalized_carrying' => (float) $capitalizedCarrying,
            'total_cogs' => (float) $totalCogs,
            'gross_profit' => (float) $grossProfit,
            'n3_lifo_chg' => (float) $lifoAdjustment,
        ]);

        return [
            'is_raw_mat' => (float) $rawMaterials,
            'is_labor' => (float) $labor,
            'is_overhead' => (float) $overhead,
            'is_end_inv' => (float) $endingInventory,
            'is_lifo_adj' => (float) $lifoAdjustment,
            'is_carry' => (float) $carryingExpense,
            'n3_raw_mat' => (float) $rawMatInventory,
            'n3_wip' => (float) $wipInventory,
            'n3_fg' => (float) $finishedGoods,
            'n3_in_transit' => (float) $inTransit,
            'n3_lifo_res' => (float) $lifoAdjustment,
            'n3_lifo_chg' => (float) $lifoAdjustment,
            'n3_overhead' => (float) $overhead,
        ];
    }

    /**
     * @param  array{
     *     inputs: array{decisions: array<string, array<string, mixed>>, parameters: array<string, mixed>},
     *     computed: array<string, mixed>
     * }  $context
     * @return array<string, float>
     */
    private function calculateOperatingExpensesAndWarranty(array &$context): array
    {
        $inputs = $context['inputs'];
        $computed = $context['computed'];
        $decisions = $inputs['decisions'];
        $parameters = $inputs['parameters'];

        $production = $decisions['production'] ?? [];
        $quality = $decisions['quality'] ?? [];
        $logistics = $decisions['logistics'] ?? [];
        $marketing = $decisions['marketing'] ?? [];
        $notes = $decisions['notes_elections'] ?? [];

        $grossRevenue = $this->number($computed, 'is_p1_rev') + $this->number($computed, 'is_p2_rev');
        $netRevenue = $grossRevenue - $this->number($computed, 'is_returns') - $this->number($computed, 'is_rebates');

        $marketingExpense = $grossRevenue * $this->number($marketing, 'marketing_budget_pct');

        $logisticsMode = strtolower((string) ($logistics['logistics_mode'] ?? ''));
        $logisticsUnitCost = $this->requiredNumber($parameters, "logistics_{$logisticsMode}_cost");
        $freight = $this->number($computed, 'total_units_sold') * $logisticsUnitCost;

        $onTimeRate = $this->requiredNumber($parameters, "logistics_{$logisticsMode}_on_time_rate");
        $lateUnits = $this->number($computed, 'total_units_sold') * (1 - $onTimeRate);
        $slPenaltyMagnitude = $lateUnits * $this->requiredNumber($parameters, 'sl_penalty_per_unit');
        $slClass = (string) ($notes['sl_class'] ?? '');
        // The engine produces magnitude only; Batch 4 statement rendering reads sl_class for presentation.
        $slPenalties = $slPenaltyMagnitude;

        $r2Revenue = $this->number($computed, 'n2_r2_p1') + $this->number($computed, 'n2_r2_p2');
        $r3Revenue = $this->number($computed, 'n2_r3_p1') + $this->number($computed, 'n2_r3_p2');
        $r2ExciseBase = $r2Revenue * $this->requiredNumber($parameters, 'excise_rate_r2');
        $r3ExciseBase = $r3Revenue * $this->requiredNumber($parameters, 'excise_rate_r3');

        if ((string) ($production['postponed_flag'] ?? '') === 'YES') {
            $dutySaving = $this->number($production, 'postponed_pct') * $this->requiredNumber($parameters, 'postponed_duty_saving');
            $r2Excise = $r2ExciseBase * (1 - $dutySaving);
            $r3Excise = $r3ExciseBase * (1 - $dutySaving);
        } else {
            $r2Excise = $r2ExciseBase;
            $r3Excise = $r3ExciseBase;
        }

        $excise = $r2Excise + $r3Excise;

        $inspectionLevel = strtolower((string) ($quality['inspection_level'] ?? ''));
        $inspectionUnitCost = $this->requiredNumber($parameters, "inspection_{$inspectionLevel}_cost");
        $inspection = $this->number($computed, 'total_production') * $inspectionUnitCost;

        $depreciation = $this->periodDepreciation($notes, $parameters);
        $periodDepreciation = $depreciation['mfg'] + $depreciation['tech'] + $depreciation['dc'];
        $admin = $this->requiredNumber($parameters, 'admin_overhead') + $periodDepreciation;

        $warrantyExpense = $netRevenue * $this->number($notes, 'warranty_rate');
        $warrantyPaid = $warrantyExpense * $this->requiredNumber($parameters, 'warranty_claims_rate');
        $warranty = $this->rollForward(0.0, $warrantyExpense, $warrantyPaid);

        $slExpense = $slPenaltyMagnitude;
        $slPaid = $slExpense * $this->requiredNumber($parameters, 'sl_payment_rate');
        $serviceLevel = $this->rollForward(0.0, $slExpense, $slPaid);

        $exciseAccrued = $excise;
        $excisePaid = $exciseAccrued * $this->requiredNumber($parameters, 'excise_payment_rate');
        $exciseRollForward = $this->rollForward(0.0, $exciseAccrued, $excisePaid);

        $supplierCommitment = $this->number($computed, 'total_production') * $this->number($computed, 'blended_cost');
        $poFob = (string) ($notes['proc_terms'] ?? '') === 'FOB Shipping Point' ? 1.0 : 0.0;
        $leaseCommitment = 0.0;

        $totalOpEx = $marketingExpense + $freight + $slPenalties + $excise + $inspection + $admin + $warrantyExpense;
        $operatingIncome = $this->number($computed, 'gross_profit') - $totalOpEx;

        $context['computed'] = array_merge($context['computed'], [
            'net_revenue' => (float) $netRevenue,
            'period_depr' => (float) $periodDepreciation,
            'depr_mfg' => (float) $depreciation['mfg'],
            'depr_tech' => (float) $depreciation['tech'],
            'depr_dc' => (float) $depreciation['dc'],
            'sl_class' => $slClass,
            'sl_penalty_magnitude' => (float) $slPenaltyMagnitude,
            'total_opex' => (float) $totalOpEx,
            'operating_income' => (float) $operatingIncome,
            'n6_war_close' => (float) $warranty['close'],
            'n6_sl_close' => (float) $serviceLevel['close'],
            'n6_exc_close' => (float) $exciseRollForward['close'],
        ]);

        return [
            'is_marketing' => (float) $marketingExpense,
            'is_freight' => (float) $freight,
            'is_sl_penalties' => (float) $slPenalties,
            'is_excise' => (float) $excise,
            'is_inspection' => (float) $inspection,
            'is_admin' => (float) $admin,
            'is_warranty' => (float) $warrantyExpense,
            'n6_supplier' => (float) $supplierCommitment,
            'n6_po_fob' => (float) $poFob,
            'n6_lease' => (float) $leaseCommitment,
            'n6_war_open' => (float) $warranty['open'],
            'n6_war_exp' => (float) $warranty['addition'],
            'n6_war_paid' => (float) $warranty['paid'],
            'n6_war_close' => (float) $warranty['close'],
            'n6_sl_open' => (float) $serviceLevel['open'],
            'n6_sl_exp' => (float) $serviceLevel['addition'],
            'n6_sl_paid' => (float) $serviceLevel['paid'],
            'n6_sl_close' => (float) $serviceLevel['close'],
            'n6_exc_open' => (float) $exciseRollForward['open'],
            'n6_exc_acc' => (float) $exciseRollForward['addition'],
            'n6_exc_paid' => (float) $exciseRollForward['paid'],
            'n6_exc_close' => (float) $exciseRollForward['close'],
        ];
    }

    /**
     * @param  array{
     *     inputs: array{decisions: array<string, array<string, mixed>>, parameters: array<string, mixed>},
     *     computed: array<string, mixed>
     * }  $context
     * @return array<string, float>
     */
    private function calculateBelowTheLine(array &$context): array
    {
        $parameters = $context['inputs']['parameters'];
        $computed = $context['computed'];

        $creditScore = $this->calculateCreditScore($computed);
        $creditTier = $this->assignCreditTier($creditScore, $parameters);

        // Task 85 replaces the Task 84 temporary hardcoded debt assumption with the scenario parameter starting_debt.
        $startingDebt = $this->requiredNumber($parameters, 'starting_debt');
        $interest = $startingDebt * ($creditTier['rate'] / 4);
        $taxableIncome = $this->number($computed, 'operating_income') - $interest;
        $tax = max(0, $taxableIncome) * $this->requiredNumber($parameters, 'tax_rate');
        $netIncome = $taxableIncome - $tax;
        $other = 0.0;

        $context['computed'] = array_merge($context['computed'], [
            'credit_score' => (float) $creditScore,
            'credit_tier' => $creditTier['tier'],
            'interest_rate' => (float) $creditTier['rate'],
            'borrowing_limit' => (float) $creditTier['limit'],
            'draw_rate' => (float) $creditTier['rate'],
            'is_interest' => (float) $interest,
            'taxable_income' => (float) $taxableIncome,
            'is_tax' => (float) $tax,
            'net_income' => (float) $netIncome,
        ]);

        return [
            'is_interest' => (float) $interest,
            'is_other' => (float) $other,
            'is_tax' => (float) $tax,
            'n5_rate' => (float) $creditTier['rate'],
            'n5_limit' => (float) $creditTier['limit'],
            'n5_draw_rate' => (float) $creditTier['rate'],
        ];
    }

    /**
     * @param  array{
     *     inputs: array{decisions: array<string, array<string, mixed>>, parameters: array<string, mixed>},
     *     computed: array<string, mixed>
     * }  $context
     * @return array<string, float>
     */
    private function calculateBalanceSheetAndPpe(array &$context): array
    {
        $inputs = $context['inputs'];
        $computed = $context['computed'];
        $decisions = $inputs['decisions'];
        $parameters = $inputs['parameters'];
        $production = $decisions['production'] ?? [];

        $startingCash = $this->requiredNumber($parameters, 'starting_cash');
        // Simplified until Task 86 full cash flow reconciliation.
        $operatingCashApprox = $this->number($computed, 'net_income') + $this->number($computed, 'period_depr');
        $cash = $startingCash + $operatingCashApprox;

        $startingAr = $this->requiredNumber($parameters, 'starting_ar');
        $accountsReceivable = $startingAr + ($this->number($computed, 'net_revenue') * 0.20);

        $endingInventory = $this->number($computed, 'ending_inventory');
        $inventory = $endingInventory + $this->number($computed, 'capitalized_carrying');

        $grossPpeMfg = $this->requiredNumber($parameters, 'gross_ppe_mfg');
        $grossPpeTech = $this->requiredNumber($parameters, 'gross_ppe_tech');
        $grossPpeDc = $this->requiredNumber($parameters, 'gross_ppe_dc');
        $ppeGross = $grossPpeMfg + $grossPpeTech + $grossPpeDc;

        $startingAccumDepr = $this->requiredNumber($parameters, 'starting_accum_depr');
        $totalGross = max($ppeGross, 1);
        $startingMfgDepr = $startingAccumDepr * ($grossPpeMfg / $totalGross);
        $startingTechDepr = $startingAccumDepr * ($grossPpeTech / $totalGross);
        $startingDcDepr = $startingAccumDepr * ($grossPpeDc / $totalGross);

        $mfgDepreciation = $startingMfgDepr + $this->number($computed, 'depr_mfg');
        $techDepreciation = $startingTechDepr + $this->number($computed, 'depr_tech');
        $dcDepreciation = $startingDcDepr + $this->number($computed, 'depr_dc');
        $accumulatedDepreciation = $mfgDepreciation + $techDepreciation + $dcDepreciation;

        $mfgNet = $grossPpeMfg - $mfgDepreciation;
        $techNet = $grossPpeTech - $techDepreciation;
        $dcNet = $grossPpeDc - $dcDepreciation;

        $maxCapacity = $this->number($production, 'shifts') * $this->requiredNumber($parameters, 'capacity_per_shift');
        $utilizationRate = min(1.0, $this->number($computed, 'total_production') / max($maxCapacity, 1));

        $rawMaterialsPurchases = $this->number($computed, 'total_production') * $this->number($computed, 'blended_cost');
        $startingAp = $this->requiredNumber($parameters, 'starting_ap');
        $accountsPayable = $startingAp + ($rawMaterialsPurchases * 0.30);

        $startingDebt = $this->requiredNumber($parameters, 'starting_debt');
        $currentDebt = $startingDebt * 0.10;
        $longTermDebt = $startingDebt - $currentDebt;
        $netIncome = $this->number($computed, 'net_income');

        $rebateOpen = 0.0;
        $rebatePaid = $this->number($computed, 'n2_rebate_added') * $this->requiredNumber($parameters, 'rebate_payment_rate');

        $context['computed'] = array_merge($context['computed'], [
            'bs_cash' => (float) $cash,
            'bs_ar' => (float) $accountsReceivable,
            'bs_inventory' => (float) $inventory,
            'bs_ppe_gross' => (float) $ppeGross,
            'bs_accum_depr' => (float) $accumulatedDepreciation,
            'bs_ap' => (float) $accountsPayable,
            'bs_curr_ltd' => (float) $currentDebt,
            'bs_ltd' => (float) $longTermDebt,
            'bs_retained' => (float) ($this->requiredNumber($parameters, 'starting_retained') + $netIncome),
            'bs_prepaid' => 0.0,
            'bs_warranty_res' => (float) $this->number($computed, 'n6_war_close'),
            'bs_sl_accrual' => (float) $this->number($computed, 'n6_sl_close'),
            'bs_excise' => (float) $this->number($computed, 'n6_exc_close'),
            'bs_common' => (float) $this->requiredNumber($parameters, 'starting_equity'),
            'bs_curr_ni' => (float) $netIncome,
            'n4_disposal_proc' => 0.0,
            'total_debt' => (float) ($currentDebt + $longTermDebt),
            'starting_cash' => (float) $startingCash,
            'ar_change' => (float) ($accountsReceivable - $startingAr),
            'ap_change' => (float) ($accountsPayable - $startingAp),
            // Current-period ending_inventory is treated as the opening baseline until Task 86 cash-flow reconciliation.
            'inventory_change' => (float) ($inventory - $endingInventory),
        ]);

        return [
            'bs_cash' => (float) $cash,
            'bs_ar' => (float) $accountsReceivable,
            'bs_inventory' => (float) $inventory,
            'bs_prepaid' => 0.0,
            'bs_ppe_gross' => (float) $ppeGross,
            'bs_accum_depr' => (float) $accumulatedDepreciation,
            'bs_rou' => 0.0,
            'bs_tech_net' => (float) $techNet,
            'bs_ap' => (float) $accountsPayable,
            'bs_wages' => 0.0,
            'bs_mkt' => 0.0,
            'bs_warranty_res' => (float) $this->number($computed, 'n6_war_close'),
            'bs_sl_accrual' => (float) $this->number($computed, 'n6_sl_close'),
            'bs_excise' => (float) $this->number($computed, 'n6_exc_close'),
            'bs_curr_ltd' => (float) $currentDebt,
            'bs_def_rev' => 0.0,
            'bs_ltd' => (float) $longTermDebt,
            'bs_lease' => 0.0,
            'bs_dtl' => 0.0,
            'bs_common' => (float) $this->requiredNumber($parameters, 'starting_equity'),
            'bs_retained' => (float) ($this->requiredNumber($parameters, 'starting_retained') + $netIncome),
            'bs_curr_ni' => (float) $netIncome,
            'n2_rebate_open' => (float) $rebateOpen,
            'n2_rebate_paid' => (float) $rebatePaid,
            'n4_mfg_gross' => (float) $grossPpeMfg,
            'n4_mfg_depr' => (float) $mfgDepreciation,
            'n4_mfg_net' => (float) $mfgNet,
            'n4_tech_gross' => (float) $grossPpeTech,
            'n4_tech_depr' => (float) $techDepreciation,
            'n4_tech_net' => (float) $techNet,
            'n4_dc_gross' => (float) $grossPpeDc,
            'n4_dc_depr' => (float) $dcDepreciation,
            'n4_dc_net' => (float) $dcNet,
            'n4_cwip' => 0.0,
            'n4_util_rate' => (float) $utilizationRate,
            'n4_disposal_nbv' => 0.0,
            'n4_disposal_proc' => 0.0,
            'n4_disposal_gain' => 0.0,
        ];
    }

    /**
     * @param  array{
     *     inputs: array{decisions: array<string, array<string, mixed>>, parameters: array<string, mixed>},
     *     computed: array<string, mixed>
     * }  $context
     * @return array<string, float>
     */
    private function calculateCashFlowAndDebtDetails(array &$context): array
    {
        $parameters = $context['inputs']['parameters'];
        $computed = $context['computed'];

        $startingCash = $this->requiredNumber($parameters, 'starting_cash');
        $startingAr = $this->requiredNumber($parameters, 'starting_ar');
        $startingInventory = $this->requiredNumber($parameters, 'starting_inventory');
        $startingAp = $this->requiredNumber($parameters, 'starting_ap');

        $netIncome = $this->number($computed, 'net_income');
        $periodDepreciation = $this->number($computed, 'period_depr');
        $lifoChange = $this->number($computed, 'n3_lifo_chg');
        $accountsReceivable = $this->number($computed, 'bs_ar');
        $inventory = $this->number($computed, 'bs_inventory');
        $accountsPayable = $this->number($computed, 'bs_ap');
        $warrantyReserve = $this->number($computed, 'bs_warranty_res');
        $slAccrual = $this->number($computed, 'bs_sl_accrual');
        $exciseAccrual = $this->number($computed, 'bs_excise');

        $arChangeSigned = $accountsReceivable - $startingAr;
        $inventoryChangeSigned = $inventory - $startingInventory;
        $apChangeSigned = $accountsPayable - $startingAp;
        $accruedChangeSigned = $this->number($computed, 'n6_war_close')
            + $this->number($computed, 'n6_sl_close')
            + $this->number($computed, 'n6_exc_close');

        // Change fields are stored as positive magnitudes, while operating cash uses signed working-capital deltas.
        $operatingCash = $netIncome
            + $periodDepreciation
            + $lifoChange
            - $arChangeSigned
            - $inventoryChangeSigned
            + $apChangeSigned
            + $accruedChangeSigned;

        $capexMfg = $this->requiredNumber($parameters, 'capex_mfg');
        $capexTech = $this->requiredNumber($parameters, 'capex_tech');
        $capexDc = $this->requiredNumber($parameters, 'capex_dc');
        $disposalProceeds = $this->number($computed, 'n4_disposal_proc');
        $investingCash = -$capexMfg - $capexTech - $capexDc + $disposalProceeds;

        $currentDebt = $this->number($computed, 'bs_curr_ltd');
        $longTermDebt = $this->number($computed, 'bs_ltd');
        $borrowRepayment = $currentDebt * $this->requiredNumber($parameters, 'borrow_repay_rate');
        $leasePayment = $this->requiredNumber($parameters, 'lease_payment_per_period');
        $equityProceeds = 0.0;
        $financingCashPreAutodraw = -$borrowRepayment - $leasePayment + $equityProceeds;
        $endingCashPreAutodraw = $startingCash + $operatingCash + $investingCash + $financingCashPreAutodraw;

        $minimumCashBuffer = $this->requiredNumber($parameters, 'minimum_cash_buffer');
        $borrowingLimit = $this->number($computed, 'borrowing_limit');
        $autoDrawAmount = $endingCashPreAutodraw < $minimumCashBuffer
            ? min($minimumCashBuffer - $endingCashPreAutodraw, $borrowingLimit)
            : 0.0;

        $financingCash = $autoDrawAmount - $borrowRepayment - $leasePayment + $equityProceeds;
        // Option C single-pass auto-draw: proceeds add to bs_cash; new-debt interest impact is deferred to next period.
        $endingCash = $startingCash + $operatingCash + $investingCash + $financingCash;

        $closingTotalDebt = $currentDebt + $longTermDebt + $autoDrawAmount - $borrowRepayment;
        $currentAssets = $endingCash + $accountsReceivable + $inventory + $this->number($computed, 'bs_prepaid');
        $currentLiabilities = $accountsPayable + $warrantyReserve + $slAccrual + $exciseAccrual + $currentDebt;
        $totalEquity = $this->number($computed, 'bs_common')
            + $this->number($computed, 'bs_retained')
            + $this->number($computed, 'bs_curr_ni');
        $netRevenue = $this->number($computed, 'net_revenue');
        $operatingIncome = $this->number($computed, 'operating_income');
        $interest = $this->number($computed, 'is_interest');

        $context['computed'] = array_merge($context['computed'], [
            'bs_cash' => (float) $endingCash,
            'cf_operating_cash' => (float) $operatingCash,
            'cf_investing_cash' => (float) $investingCash,
            'cf_financing_cash' => (float) $financingCash,
            'n5_balance' => (float) $closingTotalDebt,
            'n5_auto_draw' => (float) $autoDrawAmount,
        ]);

        return [
            'bs_cash' => (float) $endingCash,
            'cf_net_income' => (float) $netIncome,
            'cf_depr' => (float) $periodDepreciation,
            'cf_rou' => 0.0,
            'cf_lifo' => (float) $lifoChange,
            'cf_ar_chg' => (float) abs($arChangeSigned),
            'cf_inv_chg' => (float) abs($inventoryChangeSigned),
            'cf_prepaid_chg' => 0.0,
            'cf_ap_chg' => (float) abs($apChangeSigned),
            'cf_accrued_chg' => (float) abs($accruedChangeSigned),
            'cf_warranty_chg' => (float) abs($this->number($computed, 'n6_war_close')),
            'cf_def_rev_chg' => 0.0,
            'cf_excise_chg' => (float) abs($this->number($computed, 'n6_exc_close')),
            'cf_capex_mfg' => (float) $capexMfg,
            'cf_capex_tech' => (float) $capexTech,
            'cf_capex_dc' => (float) $capexDc,
            'cf_disposal' => (float) $disposalProceeds,
            'cf_borrow_proc' => (float) $autoDrawAmount,
            'cf_borrow_repay' => (float) $borrowRepayment,
            'cf_lease_pmt' => (float) $leasePayment,
            'cf_equity' => (float) $equityProceeds,
            'cf_beg_cash' => (float) $startingCash,
            'cf_cash_interest' => (float) $interest,
            'cf_cash_tax' => (float) $this->number($computed, 'is_tax'),
            'n5_balance' => (float) $closingTotalDebt,
            'n5_auto_draw' => (float) $autoDrawAmount,
            'n5_mat_y1' => (float) $currentDebt,
            'n5_mat_y2' => (float) ($longTermDebt * 0.40),
            'n5_mat_beyond' => (float) ($longTermDebt * 0.60),
            'n5_cov_curr' => (float) ($currentLiabilities > 0 ? $currentAssets / $currentLiabilities : 0.0),
            'n5_cov_de' => (float) ($totalEquity > 0 ? $closingTotalDebt / $totalEquity : 0.0),
            'n5_cov_margin' => (float) ($netRevenue > 0 ? $operatingIncome / $netRevenue : 0.0),
            'n5_cov_interest' => (float) ($interest > 0 ? $operatingIncome / $interest : 0.0),
            'n5_cov_cash' => (float) ($minimumCashBuffer > 0 ? $endingCash / $minimumCashBuffer : 0.0),
            'n5_int_recon' => (float) $interest,
        ];
    }

    private function elasticDemand(float $forecast, float $price, float $basePrice, float $elasticity): float
    {
        if ($forecast <= 0 || $price <= 0 || $basePrice <= 0) {
            return 0.0;
        }

        return (float) round($forecast * (($price / $basePrice) ** $elasticity));
    }

    /**
     * @param  array{r1: float, r2: float, r3: float}  $regionalDemand
     * @return array{r1: float, r2: float, r3: float}
     */
    private function allocateRegionalSold(array $regionalDemand, float $sold): array
    {
        $totalDemand = array_sum($regionalDemand);

        if ($totalDemand <= 0 || $sold <= 0) {
            return ['r1' => 0.0, 'r2' => 0.0, 'r3' => 0.0];
        }

        $r1 = (float) round($sold * $regionalDemand['r1'] / $totalDemand);
        $r2 = (float) round($sold * $regionalDemand['r2'] / $totalDemand);

        return [
            'r1' => $r1,
            'r2' => $r2,
            'r3' => (float) ($sold - $r1 - $r2),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function number(array $values, string $key): float
    {
        return (float) ($values[$key] ?? 0);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function requiredParameter(array $parameters, string $key): mixed
    {
        if (! array_key_exists($key, $parameters)) {
            throw new InvalidArgumentException("Missing required scenario parameter: {$key}");
        }

        return $parameters[$key];
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function requiredNumber(array $parameters, string $key): float
    {
        $value = $this->requiredParameter($parameters, $key);

        if (! is_numeric($value)) {
            throw new InvalidArgumentException("Scenario parameter {$key} must be numeric.");
        }

        return (float) $value;
    }

    /**
     * @return array{open: float, addition: float, paid: float, close: float}
     */
    private function rollForward(float $opening, float $addition, float $payment): array
    {
        return [
            'open' => $opening,
            'addition' => $addition,
            'paid' => $payment,
            'close' => $opening + $addition - $payment,
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array{assets: float, liabilities: float, equity: float, liabilities_and_equity: float, difference: float}
     */
    private function balanceSheetTotals(array $result): array
    {
        // FIELD_KEYS currently models bs_tech_net as a separate technology asset outside bs_ppe_gross.
        // Task 88 golden-run reconciliation can decide whether that convention should become enforced.
        $assets = $this->number($result, 'bs_cash')
            + $this->number($result, 'bs_ar')
            + $this->number($result, 'bs_inventory')
            + $this->number($result, 'bs_prepaid')
            + $this->number($result, 'bs_ppe_gross')
            - $this->number($result, 'bs_accum_depr')
            + $this->number($result, 'bs_rou')
            + $this->number($result, 'bs_tech_net');

        $liabilities = $this->number($result, 'bs_ap')
            + $this->number($result, 'bs_wages')
            + $this->number($result, 'bs_mkt')
            + $this->number($result, 'bs_warranty_res')
            + $this->number($result, 'bs_sl_accrual')
            + $this->number($result, 'bs_excise')
            + $this->number($result, 'bs_curr_ltd')
            + $this->number($result, 'bs_def_rev')
            + $this->number($result, 'bs_ltd')
            + $this->number($result, 'bs_lease')
            + $this->number($result, 'bs_dtl');

        $equity = $this->number($result, 'bs_common')
            + $this->number($result, 'bs_retained')
            + $this->number($result, 'bs_curr_ni');

        $liabilitiesAndEquity = $liabilities + $equity;

        return [
            'assets' => (float) $assets,
            'liabilities' => (float) $liabilities,
            'equity' => (float) $equity,
            'liabilities_and_equity' => (float) $liabilitiesAndEquity,
            'difference' => (float) ($assets - $liabilitiesAndEquity),
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function assertBalanceSheetReasonable(array $result, float $tolerance = 1.0): void
    {
        $totals = $this->balanceSheetTotals($result);

        if (abs($totals['difference']) > $tolerance) {
            throw new InvalidArgumentException(
                "Balance sheet difference {$totals['difference']} exceeds tolerance {$tolerance}."
            );
        }
    }

    private function supplierParameterKey(string $supplier, string $attribute): string
    {
        return 'supplier_'.strtolower($supplier).'_'.$attribute;
    }

    /**
     * @param  array<string, mixed>  $computed
     */
    private function calculateCreditScore(array $computed): float
    {
        $netRevenue = max($this->number($computed, 'net_revenue'), 1);
        $operatingMargin = $this->number($computed, 'operating_income') / $netRevenue;
        $grossMargin = $this->number($computed, 'gross_profit') / $netRevenue;
        $expenseRatio = $this->number($computed, 'total_opex') / $netRevenue;

        $marginScore = $this->clamp($operatingMargin * 200, 0, 100);
        $grossScore = $this->clamp($grossMargin * 200, 0, 100);
        $efficiencyScore = $this->clamp(100 - ($expenseRatio * 100), 0, 100);

        return $this->clamp(
            ($marginScore * 0.50) + ($grossScore * 0.30) + ($efficiencyScore * 0.20),
            0,
            100,
        );
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{tier: string, rate: float, limit: float}
     */
    private function assignCreditTier(float $score, array $parameters): array
    {
        foreach (['excellent', 'good', 'fair', 'poor'] as $tier) {
            if ($score >= $this->requiredNumber($parameters, "credit_tier_{$tier}_min_score")) {
                return [
                    'tier' => ucfirst($tier),
                    'rate' => $this->requiredNumber($parameters, "credit_tier_{$tier}_rate"),
                    'limit' => $this->requiredNumber($parameters, "credit_tier_{$tier}_limit"),
                ];
            }
        }

        return [
            'tier' => 'Distressed',
            'rate' => $this->requiredNumber($parameters, 'credit_tier_distressed_rate'),
            'limit' => $this->requiredNumber($parameters, 'credit_tier_distressed_limit'),
        ];
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return min($max, max($min, $value));
    }

    /**
     * @param  array<string, mixed>  $notes
     * @param  array<string, mixed>  $parameters
     * @return array{mfg: float, tech: float, dc: float}
     */
    private function periodDepreciation(array $notes, array $parameters): array
    {
        $method = (string) ($notes['depr_method'] ?? '');
        $multiplier = $method === 'Straight-Line' ? 1.0 : 2.0;

        return [
            'mfg' => $this->requiredNumber($parameters, 'gross_ppe_mfg') * ($multiplier / max($this->number($notes, 'life_mfg'), 1) / 4),
            'tech' => $this->requiredNumber($parameters, 'gross_ppe_tech') * ($multiplier / max($this->number($notes, 'life_tech'), 1) / 4),
            'dc' => $this->requiredNumber($parameters, 'gross_ppe_dc') * ($multiplier / max($this->number($notes, 'life_dc'), 1) / 4),
        ];
    }
}
