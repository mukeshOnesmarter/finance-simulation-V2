<?php

namespace Database\Seeders;

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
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
        $cfScenario = Scenario::query()
            ->where('product_id', $cfProduct->id)
            ->where('code', ScenarioCode::MANUFACTURING->value)
            ->firstOrFail();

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

        $this->copyDecisionCategories($cfScenario, $scenario);
        $this->copyScenarioParameters($cfScenario, $scenario);

        app(CfxScenarioConfigService::class)->persistForScenario($scenario, $this->config());
    }

    private function copyDecisionCategories(Scenario $source, Scenario $target): void
    {
        $source->decisionCategories()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->each(function (ScenarioDecisionCategory $category) use ($target): void {
                ScenarioDecisionCategory::updateOrCreate(
                    [
                        'scenario_id' => $target->id,
                        'code' => $category->code,
                    ],
                    [
                        'display_name' => $category->display_name,
                        'sort_order' => $category->sort_order,
                        'input_fields' => $category->input_fields,
                    ],
                );
            });
    }

    private function copyScenarioParameters(Scenario $source, Scenario $target): void
    {
        $source->parameters()
            ->orderBy('parameter_key')
            ->get()
            ->each(function (ScenarioParameter $parameter) use ($target): void {
                ScenarioParameter::updateOrCreate(
                    [
                        'scenario_id' => $target->id,
                        'parameter_key' => $parameter->parameter_key,
                    ],
                    [
                        'parameter_value' => $parameter->parameter_value,
                        'data_type' => $parameter->data_type,
                        'description' => $parameter->description,
                    ],
                );
            });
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
