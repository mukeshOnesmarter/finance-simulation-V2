<?php

namespace Database\Seeders;

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use Illuminate\Database\Seeder;

class CfManufacturingScenarioSeeder extends Seeder
{
    private const ENGINE_CLASS = 'App\\Services\\Engines\\CorporateFinance\\ManufacturingCFEngine';

    public function run(): void
    {
        $cfProduct = Product::where('code', ProductCode::CF->value)->firstOrFail();

        $scenario = Scenario::updateOrCreate(
            [
                'product_id' => $cfProduct->id,
                'code' => ScenarioCode::MANUFACTURING->value,
            ],
            [
                'name' => 'CF Manufacturing',
                'narrative_text' => 'Placeholder narrative for the Corporate Finance manufacturing scenario.',
                'version' => '1.0',
                'engine_class_name' => self::ENGINE_CLASS,
                'active' => true,
            ],
        );

        foreach (self::decisionCategories() as $sortOrder => $category) {
            ScenarioDecisionCategory::updateOrCreate(
                [
                    'scenario_id' => $scenario->id,
                    'code' => $category['code'],
                ],
                [
                    'display_name' => $category['display_name'],
                    'sort_order' => $sortOrder + 1,
                    'input_fields' => self::inputFieldsForCategory($category['code']),
                ],
            );
        }

        $this->call(ManufacturingCfScenarioParameterSeeder::class);
    }

    /**
     * @return array<int, array{code: string, display_name: string}>
     */
    public static function decisionCategories(): array
    {
        return [
            ['code' => 'forecasting', 'display_name' => 'Forecasting'],
            ['code' => 'sourcing', 'display_name' => 'Sourcing'],
            ['code' => 'pricing', 'display_name' => 'Pricing'],
            ['code' => 'production', 'display_name' => 'Production'],
            ['code' => 'marketing', 'display_name' => 'Marketing'],
            ['code' => 'quality', 'display_name' => 'Quality'],
            ['code' => 'logistics', 'display_name' => 'Logistics'],
            ['code' => 'notes_elections', 'display_name' => 'Notes Elections'],
            ['code' => 'certification', 'display_name' => 'Certification'],
        ];
    }

    /**
     * @return array{fields: array<int, array<string, mixed>>, version: string, source: string}
     */
    public static function inputFieldsForCategory(string $code): array
    {
        if ($code === 'forecasting') {
            return [
                'fields' => [
                    [
                        'key' => 'forecast_p1_r1',
                        'label' => 'P1 Demand Forecast — R1 (Northeast)',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Estimated P1 unit demand for the Northeast region.',
                    ],
                    [
                        'key' => 'forecast_p1_r2',
                        'label' => 'P1 Demand Forecast — R2 (Central)',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Estimated P1 unit demand for the Central region.',
                    ],
                    [
                        'key' => 'forecast_p1_r3',
                        'label' => 'P1 Demand Forecast — R3 (West)',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Estimated P1 unit demand for the West region.',
                    ],
                    [
                        'key' => 'forecast_p2_r1',
                        'label' => 'P2 Demand Forecast — R1 (Northeast)',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Estimated P2 (premium product) unit demand for the Northeast region.',
                    ],
                    [
                        'key' => 'forecast_p2_r2',
                        'label' => 'P2 Demand Forecast — R2 (Central)',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Estimated P2 (premium product) unit demand for the Central region.',
                    ],
                    [
                        'key' => 'forecast_p2_r3',
                        'label' => 'P2 Demand Forecast — R3 (West)',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Estimated P2 (premium product) unit demand for the West region.',
                    ],
                    [
                        'key' => 'forecast_confidence',
                        'label' => 'Forecast Confidence',
                        'type' => 'dropdown',
                        'allowed_values' => ['low', 'medium', 'high'],
                        'default' => 'medium',
                        'help_text' => "Confidence level for this quarter's demand forecast.",
                    ],
                ],
                'version' => 'phase_4_batch_2',
                'source' => 'phase_4_batch_2_task_80d',
            ];
        }

        if ($code === 'pricing') {
            return [
                'fields' => [
                    [
                        'key' => 'price_p1_r1',
                        'label' => 'P1 Price — R1 (Northeast)',
                        'type' => 'number',
                        'default_from_parameter' => 'p1_base_price',
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Selling price for P1 in the Northeast region. Default from scenario base price.',
                    ],
                    [
                        'key' => 'price_p1_r2',
                        'label' => 'P1 Price — R2 (Central)',
                        'type' => 'number',
                        'default_from_parameter' => 'p1_base_price',
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Selling price for P1 in the Central region. Default from scenario base price.',
                    ],
                    [
                        'key' => 'price_p1_r3',
                        'label' => 'P1 Price — R3 (West)',
                        'type' => 'number',
                        'default_from_parameter' => 'p1_base_price',
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Selling price for P1 in the West region. Default from scenario base price.',
                    ],
                    [
                        'key' => 'price_p2_r1',
                        'label' => 'P2 Price — R1 (Northeast)',
                        'type' => 'number',
                        'default_from_parameter' => 'p2_base_price',
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Selling price for P2 in the Northeast region. Default from scenario base price.',
                    ],
                    [
                        'key' => 'price_p2_r2',
                        'label' => 'P2 Price — R2 (Central)',
                        'type' => 'number',
                        'default_from_parameter' => 'p2_base_price',
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Selling price for P2 in the Central region. Default from scenario base price.',
                    ],
                    [
                        'key' => 'price_p2_r3',
                        'label' => 'P2 Price — R3 (West)',
                        'type' => 'number',
                        'default_from_parameter' => 'p2_base_price',
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Selling price for P2 in the West region. Default from scenario base price.',
                    ],
                    [
                        'key' => 'discount_policy',
                        'label' => 'Discount Policy',
                        'type' => 'dropdown',
                        'allowed_values' => ['none', 'moderate', 'aggressive'],
                        'default' => 'none',
                        'help_text' => 'Select the discount posture for this quarter.',
                    ],
                ],
                'version' => 'phase_4_batch_2',
                'source' => 'phase_4_batch_2_task_80d',
            ];
        }

        if ($code === 'production') {
            return [
                'fields' => [
                    [
                        'key' => 'p1_production',
                        'label' => 'P1 Production Volume (units)',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Units of P1 to produce this quarter. Capacity is 250,000 units per shift.',
                    ],
                    [
                        'key' => 'p2_production',
                        'label' => 'P2 Production Volume (units)',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Units of P2 to produce this quarter. Total production (P1+P2) cannot exceed shifts × 250,000.',
                    ],
                    [
                        'key' => 'shifts',
                        'label' => 'Number of Shifts',
                        'type' => 'number',
                        'default' => 1,
                        'validation' => [
                            'min' => 1,
                            'max' => 3,
                        ],
                        'help_text' => 'Production shifts per period (1-3). Shift 3 incurs 25% overtime premium on all labor.',
                    ],
                    [
                        'key' => 'postponed_flag',
                        'label' => 'Use Postponed Production Strategy?',
                        'type' => 'dropdown',
                        'allowed_values' => ['YES', 'NO'],
                        'default' => 'NO',
                        'help_text' => 'Produce shells in R1, finish in R2/R3. Reduces excise duties (R2: 4%, R3: 6% of revenue) by 60%.',
                    ],
                    [
                        'key' => 'postponed_pct',
                        'label' => '% of R2/R3 Volume Postponed',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                            'max' => 1,
                        ],
                        'help_text' => 'Percentage of R2/R3 production using postponed strategy. Enter as decimal (0.50 = 50%). Only applies if postponed_flag is YES.',
                    ],
                ],
                'version' => 'phase_4_batch_2',
                'source' => 'phase_4_batch_2_task_80d',
            ];
        }

        if ($code === 'sourcing') {
            return [
                'fields' => [
                    [
                        'key' => 'primary_supplier',
                        'label' => 'Primary Supplier',
                        'type' => 'dropdown',
                        'allowed_values' => ['SUP001', 'SUP002', 'SUP003', 'SUP004', 'SUP005', 'SUP006'],
                        'default' => 'SUP001',
                        'help_text' => 'Primary raw material supplier. SUP001 China $120 45d 3.0% defects | SUP002 USA $195 0d 0.8% | SUP003 Germany $185 30d 0.5% | SUP004 Vietnam $115 45d 2.5% | SUP005 Mexico $150 14d 1.5% | SUP006 India $110 45d 2.8%.',
                    ],
                    [
                        'key' => 'primary_alloc',
                        'label' => 'Primary Supplier Allocation',
                        'type' => 'number',
                        'default' => 1.0,
                        'validation' => [
                            'min' => 0.5,
                            'max' => 1.0,
                        ],
                        'help_text' => 'Fraction of raw material volume from primary supplier. Enter as decimal (0.75 = 75%). Remainder goes to secondary supplier.',
                    ],
                    [
                        'key' => 'secondary_supplier',
                        'label' => 'Secondary Supplier',
                        'type' => 'dropdown',
                        'allowed_values' => ['NONE', 'SUP001', 'SUP002', 'SUP003', 'SUP004', 'SUP005', 'SUP006'],
                        'default' => 'NONE',
                        'help_text' => 'Secondary supplier for remaining raw material allocation. Select NONE to source 100% from primary.',
                    ],
                ],
                'version' => 'phase_4_batch_2',
                'source' => 'phase_4_batch_2_task_80d',
            ];
        }

        if ($code === 'marketing') {
            return [
                'fields' => [
                    [
                        'key' => 'marketing_budget_pct',
                        'label' => 'Marketing Budget % of Revenue',
                        'type' => 'number',
                        'default' => 0.05,
                        'validation' => [
                            'min' => 0,
                            'max' => 0.20,
                        ],
                        'help_text' => 'Marketing spend as fraction of gross revenue. Enter as decimal (0.05 = 5%).',
                    ],
                    [
                        'key' => 'marketing_alloc_champions',
                        'label' => 'Champions Segment Allocation',
                        'type' => 'number',
                        'default' => 0.50,
                        'validation' => [
                            'min' => 0,
                            'max' => 1.0,
                        ],
                        'help_text' => 'Fraction of marketing budget directed to Champions segment (loyal customers). Enter as decimal.',
                    ],
                    [
                        'key' => 'marketing_alloc_growth',
                        'label' => 'Growth Segment Allocation',
                        'type' => 'number',
                        'default' => 0.30,
                        'validation' => [
                            'min' => 0,
                            'max' => 1.0,
                        ],
                        'help_text' => 'Fraction of marketing budget directed to Growth segment (high-potential customers). Enter as decimal.',
                    ],
                    [
                        'key' => 'marketing_alloc_at_risk',
                        'label' => 'At-Risk Segment Allocation',
                        'type' => 'number',
                        'default' => 0.15,
                        'validation' => [
                            'min' => 0,
                            'max' => 1.0,
                        ],
                        'help_text' => 'Fraction of marketing budget directed to At-Risk segment (declining customers). Enter as decimal.',
                    ],
                    [
                        'key' => 'marketing_alloc_other',
                        'label' => 'Other Segment Allocation',
                        'type' => 'number',
                        'default' => 0.05,
                        'validation' => [
                            'min' => 0,
                            'max' => 1.0,
                        ],
                        'help_text' => 'Fraction of marketing budget directed to Other segment. Allocations should sum to 1.0 across segments.',
                    ],
                ],
                'version' => 'phase_4_batch_2',
                'source' => 'phase_4_batch_2_task_82_5',
            ];
        }

        if ($code === 'quality') {
            return [
                'fields' => [
                    [
                        'key' => 'inspection_level',
                        'label' => 'Quality Inspection Level',
                        'type' => 'dropdown',
                        'allowed_values' => ['NONE', 'BASIC', 'FULL'],
                        'default' => 'NONE',
                        'help_text' => 'NONE: $0/unit, all defects escape | BASIC: $2/unit, 70% caught | FULL: $5/unit, 95% caught.',
                    ],
                ],
                'version' => 'phase_4_batch_2',
                'source' => 'phase_4_batch_2_task_80d',
            ];
        }

        if ($code === 'logistics') {
            return [
                'fields' => [
                    [
                        'key' => 'logistics_mode',
                        'label' => 'Logistics Mode',
                        'type' => 'dropdown',
                        'allowed_values' => ['STANDARD', 'EXPRESS', 'AIR'],
                        'default' => 'STANDARD',
                        'help_text' => 'STANDARD: $8/unit, 88% on-time | EXPRESS: $15/unit, 95% on-time | AIR: $35/unit, 99% on-time.',
                    ],
                ],
                'version' => 'phase_4_batch_2',
                'source' => 'phase_4_batch_2_task_80d',
            ];
        }

        if ($code === 'notes_elections') {
            return [
                'fields' => [
                    [
                        'key' => 'fob_terms',
                        'label' => 'FOB Terms (Revenue Recognition)',
                        'type' => 'dropdown',
                        'allowed_values' => ['FOB Shipping Point', 'FOB Destination'],
                        'default' => 'FOB Destination',
                        'help_text' => 'Determines when revenue is recognized and which party bears in-transit risk.',
                    ],
                    [
                        'key' => 'inv_method',
                        'label' => 'Inventory Valuation Method',
                        'type' => 'dropdown',
                        'allowed_values' => ['FIFO', 'LIFO', 'Weighted Average'],
                        'default' => 'FIFO',
                        'help_text' => 'Method for valuing ending inventory. LIFO produces higher COGS in inflationary periods; FIFO produces higher gross margin.',
                    ],
                    [
                        'key' => 'depr_method',
                        'label' => 'Depreciation Method',
                        'type' => 'dropdown',
                        'allowed_values' => ['Straight-Line', 'Double Declining Balance'],
                        'default' => 'Straight-Line',
                        'help_text' => 'Method for depreciating fixed assets. DDB front-loads depreciation expense.',
                    ],
                    [
                        'key' => 'life_mfg',
                        'label' => 'Useful Life: Manufacturing Equipment (years)',
                        'type' => 'number',
                        'default' => 10,
                        'validation' => [
                            'min' => 5,
                            'max' => 20,
                        ],
                        'help_text' => 'Useful life applied to manufacturing equipment. Industry norm is 7-15 years.',
                    ],
                    [
                        'key' => 'life_tech',
                        'label' => 'Useful Life: Technology (years)',
                        'type' => 'number',
                        'default' => 5,
                        'validation' => [
                            'min' => 3,
                            'max' => 7,
                        ],
                        'help_text' => 'Useful life applied to technology and software. Industry norm is 3-5 years.',
                    ],
                    [
                        'key' => 'life_dc',
                        'label' => 'Useful Life: Distribution Centers (years)',
                        'type' => 'number',
                        'default' => 20,
                        'validation' => [
                            'min' => 10,
                            'max' => 30,
                        ],
                        'help_text' => 'Useful life applied to distribution center infrastructure.',
                    ],
                    [
                        'key' => 'cap_threshold',
                        'label' => 'Capitalization Threshold ($)',
                        'type' => 'dropdown',
                        'allowed_values' => ['10000', '25000', '50000'],
                        'default' => '25000',
                        'help_text' => 'Minimum capital expenditure amount that gets capitalized rather than expensed.',
                    ],
                    [
                        'key' => 'overhead_rate',
                        'label' => 'Overhead Absorption Rate (%)',
                        'type' => 'number',
                        'default' => 0.75,
                        'validation' => [
                            'min' => 0.50,
                            'max' => 1.00,
                        ],
                        'help_text' => 'Percentage of fixed manufacturing overhead absorbed into product cost. Enter as decimal (0.75 = 75%).',
                    ],
                    [
                        'key' => 'carry_cost_treat',
                        'label' => 'Inventory Carrying Cost Treatment',
                        'type' => 'dropdown',
                        'allowed_values' => ['Product Cost (Capitalize)', 'Period Cost (Expense)'],
                        'default' => 'Period Cost (Expense)',
                        'help_text' => 'Product cost treatment capitalizes carrying costs into inventory; period cost expenses them as incurred.',
                    ],
                    [
                        'key' => 'sl_class',
                        'label' => 'Service Level Penalty Classification',
                        'type' => 'dropdown',
                        'allowed_values' => ['Revenue Reduction', 'Operating Expense'],
                        'default' => 'Operating Expense',
                        'help_text' => 'Whether service level penalties reduce revenue or appear as operating expense.',
                    ],
                    [
                        'key' => 'proc_terms',
                        'label' => 'Procurement Terms',
                        'type' => 'dropdown',
                        'allowed_values' => ['FOB Shipping Point', 'FOB Destination'],
                        'default' => 'FOB Destination',
                        'help_text' => 'FOB Shipping Point recognizes in-transit inventory as an asset; FOB Destination does not.',
                    ],
                    [
                        'key' => 'rebate_method',
                        'label' => 'Volume Rebate Estimation Method',
                        'type' => 'dropdown',
                        'allowed_values' => ['Most Likely Estimate', 'Expected Value'],
                        'default' => 'Most Likely Estimate',
                        'help_text' => 'ASC 606 method for estimating variable consideration. Most likely is a single most-probable amount; expected value is probability-weighted.',
                    ],
                    [
                        'key' => 'allowance_pct',
                        'label' => 'Allowance for Doubtful Accounts (% of AR)',
                        'type' => 'number',
                        'default' => 0.02,
                        'validation' => [
                            'min' => 0,
                            'max' => 0.10,
                        ],
                        'help_text' => 'Percentage of accounts receivable estimated as uncollectible. Enter as decimal (0.02 = 2%).',
                    ],
                    [
                        'key' => 'nrv_assess',
                        'label' => 'Net Realizable Value Assessment Performed',
                        'type' => 'dropdown',
                        'allowed_values' => ['Yes', 'No'],
                        'default' => 'Yes',
                        'help_text' => 'Whether the team performed an NRV impairment test on inventory this period.',
                    ],
                    [
                        'key' => 'nrv_writedown',
                        'label' => 'NRV Write-Down Amount ($)',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Dollar amount of inventory write-down recorded if NRV assessment indicated impairment. Enter 0 if none.',
                    ],
                    [
                        'key' => 'carry_cap',
                        'label' => 'Carrying Costs Capitalized ($)',
                        'type' => 'number',
                        'default' => 0,
                        'validation' => [
                            'min' => 0,
                        ],
                        'help_text' => 'Dollar amount of carrying costs capitalized into inventory this period. Only applies if Note 1 carry_cost_treat is Product Cost. Enter 0 otherwise.',
                    ],
                    [
                        'key' => 'warranty_rate',
                        'label' => 'Warranty Reserve Rate (% of Net Revenue)',
                        'type' => 'number',
                        'default' => 0.01,
                        'validation' => [
                            'min' => 0,
                            'max' => 0.05,
                        ],
                        'help_text' => 'Percentage of net revenue accrued as warranty reserve. Enter as decimal (0.01 = 1%). Most analytically scrutinized Note 6 disclosure.',
                    ],
                ],
                'version' => 'phase_4_batch_2',
                'source' => 'phase_4_batch_2_task_80c',
            ];
        }

        return [
            'fields' => [],
            'version' => '1.0',
            'source' => 'phase_1_placeholder',
        ];
    }
}
