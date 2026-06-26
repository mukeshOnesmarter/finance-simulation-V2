<?php

namespace Database\Seeders;

use App\Enums\ProductCode;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\ScenarioParameter;
use App\Services\Cfx\CfxScenarioConfigService;
use Illuminate\Database\Seeder;

class CfxManufacturingScenarioSeeder extends Seeder
{
    public const SCENARIO_CODE = 'CFX_MANUFACTURING';

    private const ENGINE_CLASS = 'App\\Services\\Engines\\CorporateFinance\\ManufacturingCFEngine';

    public function run(): void
    {
        $this->call(CfManufacturingScenarioSeeder::class);

        $cfProduct = Product::where('code', ProductCode::CF->value)->firstOrFail();

        $scenario = Scenario::updateOrCreate(
            [
                'product_id' => $cfProduct->id,
                'code' => self::SCENARIO_CODE,
            ],
            [
                'name' => 'FLEXEE CFX Manufacturing',
                'narrative_text' => 'Configuration profile for the CFX manufacturing scenario.',
                'version' => '1.0',
                'engine_class_name' => self::ENGINE_CLASS,
                'active' => true,
            ],
        );

        app(CfxScenarioConfigService::class)->persistForScenario($scenario, $this->config());

        $this->seedDecisionCategories($scenario);
        $this->seedScenarioParameters($scenario);
    }

    private function seedDecisionCategories(Scenario $scenario): void
    {
        foreach (CfManufacturingScenarioSeeder::decisionCategories() as $sortOrder => $category) {
            ScenarioDecisionCategory::updateOrCreate(
                [
                    'scenario_id' => $scenario->id,
                    'code' => $category['code'],
                ],
                [
                    'display_name' => $category['display_name'],
                    'sort_order' => $sortOrder + 1,
                    'input_fields' => CfManufacturingScenarioSeeder::inputFieldsForCategory($category['code']),
                ],
            );
        }
    }

    private function seedScenarioParameters(Scenario $scenario): void
    {
        foreach (ManufacturingCfScenarioParameterSeeder::parameters() as $key => $value) {
            ScenarioParameter::updateOrCreate(
                [
                    'scenario_id' => $scenario->id,
                    'parameter_key' => $key,
                ],
                [
                    'parameter_value' => ['value' => $value],
                    'data_type' => ManufacturingCfScenarioParameterSeeder::dataTypeFor($value),
                    'description' => ManufacturingCfScenarioParameterSeeder::descriptionFor($key),
                ],
            );
        }
    }

    /**
     * @return array<string, int|float|bool|string>
     */
    private function config(): array
    {
        return [
            'product_variant' => CfxScenarioConfigService::PRODUCT_VARIANT_CFX,
            'build_phase_quarters' => 6,
            'adversarial_phase_quarters' => 4,
            'post_bid_phase_quarters' => 3,
            'dcf_projection_horizon_quarters' => 20,
            'dcf_wacc_annual' => 0.10,
            'dcf_terminal_growth_rate_annual' => 0.025,
            'dcf_wacc_tied_to_credit_tier' => false,
            'adversarial_proximity_weight' => 0.40,
            'adversarial_reasoning_weight' => 0.60,
            'postbid_operational_weight' => 0.60,
            'postbid_capital_structure_weight' => 0.40,
            'overall_build_weight' => 0.30,
            'overall_adversarial_weight' => 0.40,
            'overall_postbid_weight' => 0.30,
        ];
    }
}
