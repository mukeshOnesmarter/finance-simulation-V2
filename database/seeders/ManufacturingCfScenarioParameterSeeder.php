<?php

namespace Database\Seeders;

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Scenario;
use App\Models\ScenarioParameter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ManufacturingCfScenarioParameterSeeder extends Seeder
{
    public function run(): void
    {
        $scenario = Scenario::query()
            ->where('code', ScenarioCode::MANUFACTURING->value)
            ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
            ->firstOrFail();

        foreach (self::parameters() as $key => $value) {
            ScenarioParameter::updateOrCreate(
                [
                    'scenario_id' => $scenario->id,
                    'parameter_key' => $key,
                ],
                [
                    'parameter_value' => ['value' => $value],
                    'data_type' => self::dataTypeFor($value),
                    'description' => self::descriptionFor($key),
                ],
            );
        }
    }

    /**
     * @return array<string, int|float|string|bool>
     */
    public static function parameters(): array
    {
        return [
            'p1_base_price' => 500,
            'p2_base_price' => 850,

            'capacity_per_shift' => 250000,
            'overtime_premium' => 0.25,
            'carrying_cost_rate' => 0.05,
            'admin_overhead' => 500000,

            'supplier_sup001_name' => 'China',
            'supplier_sup001_cost' => 120,
            'supplier_sup001_lead_days' => 45,
            'supplier_sup001_defect_rate' => 0.030,
            'supplier_sup001_region' => 'global',
            'supplier_sup002_name' => 'USA',
            'supplier_sup002_cost' => 195,
            'supplier_sup002_lead_days' => 0,
            'supplier_sup002_defect_rate' => 0.008,
            'supplier_sup002_region' => 'regional',
            'supplier_sup003_name' => 'Germany',
            'supplier_sup003_cost' => 185,
            'supplier_sup003_lead_days' => 30,
            'supplier_sup003_defect_rate' => 0.005,
            'supplier_sup003_region' => 'global',
            'supplier_sup004_name' => 'Vietnam',
            'supplier_sup004_cost' => 115,
            'supplier_sup004_lead_days' => 45,
            'supplier_sup004_defect_rate' => 0.025,
            'supplier_sup004_region' => 'global',
            'supplier_sup005_name' => 'Mexico',
            'supplier_sup005_cost' => 150,
            'supplier_sup005_lead_days' => 14,
            'supplier_sup005_defect_rate' => 0.015,
            'supplier_sup005_region' => 'regional',
            'supplier_sup006_name' => 'India',
            'supplier_sup006_cost' => 110,
            'supplier_sup006_lead_days' => 45,
            'supplier_sup006_defect_rate' => 0.028,
            'supplier_sup006_region' => 'global',

            'seasonality_q1' => 0.85,
            'seasonality_q2' => 1.00,
            'seasonality_q3' => 1.00,
            'seasonality_q4' => 1.25,

            'marketing_champions_base_revenue_pct' => 0.50,
            'marketing_champions_retention_sensitivity' => 0.3,
            'marketing_growth_base_revenue_pct' => 0.30,
            'marketing_growth_retention_sensitivity' => 0.6,
            'marketing_at_risk_base_revenue_pct' => 0.15,
            'marketing_at_risk_retention_sensitivity' => 1.2,
            'marketing_other_base_revenue_pct' => 0.05,
            'marketing_other_retention_sensitivity' => 0.2,

            'inspection_none_catch_rate' => 0.00,
            'inspection_basic_catch_rate' => 0.70,
            'inspection_full_catch_rate' => 0.95,
            'inspection_none_cost' => 0,
            'inspection_basic_cost' => 2,
            'inspection_full_cost' => 5,

            'logistics_standard_cost' => 8,
            'logistics_express_cost' => 15,
            'logistics_air_cost' => 35,
            'logistics_standard_on_time_rate' => 0.88,
            'logistics_express_on_time_rate' => 0.95,
            'logistics_air_on_time_rate' => 0.99,

            'excise_rate_r2' => 0.04,
            'excise_rate_r3' => 0.06,
            'postponed_duty_saving' => 0.60,

            'tax_rate' => 0.25,

            'credit_tier_excellent_min_score' => 80,
            'credit_tier_excellent_rate' => 0.08,
            'credit_tier_excellent_limit' => 100000000,
            'credit_tier_good_min_score' => 60,
            'credit_tier_good_rate' => 0.12,
            'credit_tier_good_limit' => 75000000,
            'credit_tier_fair_min_score' => 40,
            'credit_tier_fair_rate' => 0.18,
            'credit_tier_fair_limit' => 50000000,
            'credit_tier_poor_min_score' => 20,
            'credit_tier_poor_rate' => 0.24,
            'credit_tier_poor_limit' => 25000000,
            'credit_tier_distressed_min_score' => 0,
            'credit_tier_distressed_rate' => 0.30,
            'credit_tier_distressed_limit' => 12500000,

            'starting_cash' => 50000000,
            'starting_equity' => 50000000,

            'warranty_claims_rate' => 0.40,
            'warranty_cost_per_claim' => 150,

            'perfect_order_on_time_weight' => 0.25,
            'perfect_order_in_full_weight' => 0.25,
            'perfect_order_damage_free_weight' => 0.25,
            'perfect_order_docs_weight' => 0.25,

            'base_demand_r1' => 400000,
            'base_demand_r2' => 300000,
            'base_demand_r3' => 250000,

            'price_elasticity' => -1.2,
            'rebate_rate' => 0.02,
            'returns_rate_on_defects' => 0.30,

            'base_labor_per_unit' => 45,
            'fixed_overhead_per_period' => 1500000,
            'inflation_rate' => 0.03,
            'inventory_raw_mat_ratio' => 0.15,
            'inventory_wip_ratio' => 0.30,
            'inventory_in_transit_ratio' => 0.08,

            'gross_ppe_mfg' => 20000000,
            'gross_ppe_tech' => 5000000,
            'gross_ppe_dc' => 15000000,
            'sl_penalty_per_unit' => 5,
            'sl_payment_rate' => 0.50,
            'excise_payment_rate' => 0.80,

            'starting_ar' => 8000000,
            'starting_ap' => 6000000,
            'starting_accum_depr' => 12000000,
            'starting_debt' => 25000000,
            'starting_retained' => 35000000,
            'rebate_payment_rate' => 0.70,

            'starting_inventory' => 8000000,
            'capex_mfg' => 500000,
            'capex_tech' => 200000,
            'capex_dc' => 100000,
            'borrow_repay_rate' => 0.25,
            'lease_payment_per_period' => 50000,
            'minimum_cash_buffer' => 1000000,
        ];
    }

    public static function dataTypeFor(int|float|string|bool $value): string
    {
        return match (true) {
            is_bool($value) => 'boolean',
            is_int($value), is_float($value) => 'number',
            default => 'string',
        };
    }

    public static function descriptionFor(string $key): string
    {
        $descriptions = [
            'price_elasticity' => 'Price elasticity coefficient for demand response to price changes. Used in demand calculation.',
            'rebate_rate' => 'Volume rebate rate applied as fraction of gross revenue. Default 0.02 = 2% of gross revenue.',
            'returns_rate_on_defects' => 'Fraction of revenue from defective units recognized as sales returns and allowances. Default 0.30 = 30%.',
            'base_labor_per_unit' => 'Direct labor cost per production unit.',
            'fixed_overhead_per_period' => 'Fixed manufacturing overhead per period before absorption election.',
            'inflation_rate' => 'Inflation rate used for LIFO reserve adjustment.',
            'inventory_raw_mat_ratio' => 'Raw materials portion of ending inventory used for Note 3 disaggregation.',
            'inventory_wip_ratio' => 'Work-in-process portion of ending inventory when postponed production is elected.',
            'inventory_in_transit_ratio' => 'In-transit inventory ratio applied when procurement terms are FOB Shipping Point.',
            'gross_ppe_mfg' => 'Manufacturing equipment gross PPE base value used in period depreciation calculation.',
            'gross_ppe_tech' => 'Technology gross PPE base value used in period depreciation calculation.',
            'gross_ppe_dc' => 'Distribution center gross PPE base value used in period depreciation calculation.',
            'sl_penalty_per_unit' => 'Dollar penalty applied per late delivery unit in service-level penalty calculation.',
            'sl_payment_rate' => 'Fraction of accrued service-level penalties paid this period.',
            'excise_payment_rate' => 'Fraction of accrued excise duty remitted this period.',
            'starting_ar' => 'Opening accounts receivable balance for single-period simulation.',
            'starting_ap' => 'Opening accounts payable balance for single-period simulation.',
            'starting_accum_depr' => 'Opening accumulated depreciation across all asset classes.',
            'starting_debt' => 'Opening long-term debt balance; replaces Task 84 hardcoded assumption.',
            'starting_retained' => 'Opening retained earnings balance for single-period simulation.',
            'rebate_payment_rate' => 'Fraction of accrued rebates paid this period in the rebate roll-forward.',
            'starting_inventory' => 'Opening inventory balance for single-period simulation.',
            'capex_mfg' => 'Quarterly manufacturing equipment capital expenditure.',
            'capex_tech' => 'Quarterly technology capital expenditure.',
            'capex_dc' => 'Quarterly distribution center capital expenditure.',
            'borrow_repay_rate' => 'Fraction of current portion of long-term debt repaid this period.',
            'lease_payment_per_period' => 'Quarterly lease payment for operating leases.',
            'minimum_cash_buffer' => 'Minimum cash threshold below which auto-draw from credit line triggers.',
        ];

        if (array_key_exists($key, $descriptions)) {
            return $descriptions[$key];
        }

        return Str::of($key)
            ->replace('_', ' ')
            ->title()
            ->prepend('Manufacturing CF parameter: ')
            ->toString();
    }
}
