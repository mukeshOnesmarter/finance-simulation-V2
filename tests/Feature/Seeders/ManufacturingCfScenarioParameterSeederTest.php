<?php

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Scenario;
use App\Models\ScenarioParameter;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ManufacturingCfScenarioParameterSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

function manufacturingCfParameterScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

function expectedManufacturingCfParameterKeys(): array
{
    return [
        'p1_base_price',
        'p2_base_price',
        'capacity_per_shift',
        'overtime_premium',
        'carrying_cost_rate',
        'admin_overhead',
        'supplier_sup001_name',
        'supplier_sup001_cost',
        'supplier_sup001_lead_days',
        'supplier_sup001_defect_rate',
        'supplier_sup001_region',
        'supplier_sup002_name',
        'supplier_sup002_cost',
        'supplier_sup002_lead_days',
        'supplier_sup002_defect_rate',
        'supplier_sup002_region',
        'supplier_sup003_name',
        'supplier_sup003_cost',
        'supplier_sup003_lead_days',
        'supplier_sup003_defect_rate',
        'supplier_sup003_region',
        'supplier_sup004_name',
        'supplier_sup004_cost',
        'supplier_sup004_lead_days',
        'supplier_sup004_defect_rate',
        'supplier_sup004_region',
        'supplier_sup005_name',
        'supplier_sup005_cost',
        'supplier_sup005_lead_days',
        'supplier_sup005_defect_rate',
        'supplier_sup005_region',
        'supplier_sup006_name',
        'supplier_sup006_cost',
        'supplier_sup006_lead_days',
        'supplier_sup006_defect_rate',
        'supplier_sup006_region',
        'seasonality_q1',
        'seasonality_q2',
        'seasonality_q3',
        'seasonality_q4',
        'marketing_champions_base_revenue_pct',
        'marketing_champions_retention_sensitivity',
        'marketing_growth_base_revenue_pct',
        'marketing_growth_retention_sensitivity',
        'marketing_at_risk_base_revenue_pct',
        'marketing_at_risk_retention_sensitivity',
        'marketing_other_base_revenue_pct',
        'marketing_other_retention_sensitivity',
        'inspection_none_catch_rate',
        'inspection_basic_catch_rate',
        'inspection_full_catch_rate',
        'inspection_none_cost',
        'inspection_basic_cost',
        'inspection_full_cost',
        'logistics_standard_cost',
        'logistics_express_cost',
        'logistics_air_cost',
        'logistics_standard_on_time_rate',
        'logistics_express_on_time_rate',
        'logistics_air_on_time_rate',
        'excise_rate_r2',
        'excise_rate_r3',
        'postponed_duty_saving',
        'tax_rate',
        'credit_tier_excellent_min_score',
        'credit_tier_excellent_rate',
        'credit_tier_excellent_limit',
        'credit_tier_good_min_score',
        'credit_tier_good_rate',
        'credit_tier_good_limit',
        'credit_tier_fair_min_score',
        'credit_tier_fair_rate',
        'credit_tier_fair_limit',
        'credit_tier_poor_min_score',
        'credit_tier_poor_rate',
        'credit_tier_poor_limit',
        'credit_tier_distressed_min_score',
        'credit_tier_distressed_rate',
        'credit_tier_distressed_limit',
        'starting_cash',
        'starting_equity',
        'warranty_claims_rate',
        'warranty_cost_per_claim',
        'perfect_order_on_time_weight',
        'perfect_order_in_full_weight',
        'perfect_order_damage_free_weight',
        'perfect_order_docs_weight',
        'base_demand_r1',
        'base_demand_r2',
        'base_demand_r3',
        'price_elasticity',
        'rebate_rate',
        'returns_rate_on_defects',
        'base_labor_per_unit',
        'fixed_overhead_per_period',
        'inflation_rate',
        'inventory_raw_mat_ratio',
        'inventory_wip_ratio',
        'inventory_in_transit_ratio',
        'gross_ppe_mfg',
        'gross_ppe_tech',
        'gross_ppe_dc',
        'sl_penalty_per_unit',
        'sl_payment_rate',
        'excise_payment_rate',
        'starting_ar',
        'starting_ap',
        'starting_accum_depr',
        'starting_debt',
        'starting_retained',
        'rebate_payment_rate',
        'starting_inventory',
        'capex_mfg',
        'capex_tech',
        'capex_dc',
        'borrow_repay_rate',
        'lease_payment_per_period',
        'minimum_cash_buffer',
    ];
}

function manufacturingCfParameter(Scenario $scenario, string $key): ScenarioParameter
{
    return ScenarioParameter::query()
        ->where('scenario_id', $scenario->id)
        ->where('parameter_key', $key)
        ->firstOrFail();
}

it('matches the expected scenario parameters schema before seeding', function () {
    expect(Schema::hasTable('scenario_parameters'))->toBeTrue()
        ->and(Schema::hasColumns('scenario_parameters', [
            'id',
            'scenario_id',
            'parameter_key',
            'parameter_value',
            'data_type',
            'description',
        ]))->toBeTrue();

    $migration = file_get_contents(database_path('migrations/2026_05_17_160004_create_scenario_parameters_table.php'));

    expect($migration)->toContain('$table->foreignId(\'scenario_id\')->constrained()->cascadeOnDelete();')
        ->and($migration)->toContain('$table->jsonb(\'parameter_value\');')
        ->and($migration)->toContain('$table->string(\'data_type\');')
        ->and($migration)->toContain('$table->text(\'description\')->nullable();')
        ->and($migration)->toContain('$table->unique([\'scenario_id\', \'parameter_key\']);');
});

it('seeds exactly the 118 Manufacturing CF scenario parameter keys', function () {
    $scenario = manufacturingCfParameterScenario();
    $expectedKeys = expectedManufacturingCfParameterKeys();

    $actualKeys = ScenarioParameter::query()
        ->where('scenario_id', $scenario->id)
        ->orderBy('parameter_key')
        ->pluck('parameter_key')
        ->all();

    sort($expectedKeys);

    expect($expectedKeys)->toHaveCount(118)
        ->and($actualKeys)->toBe($expectedKeys);
});

it('is idempotent and does not duplicate parameter rows', function () {
    $scenario = manufacturingCfParameterScenario();

    test()->seed(ManufacturingCfScenarioParameterSeeder::class);
    test()->seed(ManufacturingCfScenarioParameterSeeder::class);

    expect(ScenarioParameter::query()->where('scenario_id', $scenario->id)->count())->toBe(118)
        ->and(ScenarioParameter::query()
            ->where('scenario_id', $scenario->id)
            ->select('parameter_key', DB::raw('count(*) as row_count'))
            ->groupBy('parameter_key')
            ->havingRaw('count(*) > 1')
            ->count())->toBe(0);
});

it('stores every parameter value in wrapped JSONB shape and populates descriptions', function () {
    $scenario = manufacturingCfParameterScenario();

    ScenarioParameter::query()
        ->where('scenario_id', $scenario->id)
        ->get()
        ->each(function (ScenarioParameter $parameter): void {
            expect($parameter->parameter_value)->toBeArray()
                ->and($parameter->parameter_value)->toHaveKey('value')
                ->and($parameter->description)->not->toBeEmpty();
        });
});

it('assigns data types from the underlying value type', function () {
    $scenario = manufacturingCfParameterScenario();

    expect(manufacturingCfParameter($scenario, 'supplier_sup001_name')->data_type)->toBe('string')
        ->and(manufacturingCfParameter($scenario, 'supplier_sup002_region')->data_type)->toBe('string')
        ->and(manufacturingCfParameter($scenario, 'capacity_per_shift')->data_type)->toBe('number')
        ->and(manufacturingCfParameter($scenario, 'tax_rate')->data_type)->toBe('number');
});

it('keeps the unique scenario parameter key constraint respected', function () {
    $scenario = manufacturingCfParameterScenario();

    expect(fn () => ScenarioParameter::query()->create([
        'scenario_id' => $scenario->id,
        'parameter_key' => 'tax_rate',
        'parameter_value' => ['value' => 0.99],
        'data_type' => 'number',
        'description' => 'Duplicate tax rate for constraint coverage.',
    ]))->toThrow(QueryException::class);
});

it('roundtrips known Manufacturing CF parameter values', function () {
    $scenario = manufacturingCfParameterScenario();

    expect(manufacturingCfParameter($scenario, 'tax_rate')->parameter_value['value'])->toEqual(0.25)
        ->and(manufacturingCfParameter($scenario, 'p1_base_price')->parameter_value['value'])->toEqual(500)
        ->and(manufacturingCfParameter($scenario, 'p2_base_price')->parameter_value['value'])->toEqual(850)
        ->and(manufacturingCfParameter($scenario, 'carrying_cost_rate')->parameter_value['value'])->toEqual(0.05)
        ->and(manufacturingCfParameter($scenario, 'supplier_sup001_cost')->parameter_value['value'])->toEqual(120)
        ->and(manufacturingCfParameter($scenario, 'supplier_sup001_name')->parameter_value['value'])->toBe('China')
        ->and(manufacturingCfParameter($scenario, 'supplier_sup002_region')->parameter_value['value'])->toBe('regional')
        ->and(manufacturingCfParameter($scenario, 'logistics_air_on_time_rate')->parameter_value['value'])->toEqual(0.99)
        ->and(manufacturingCfParameter($scenario, 'credit_tier_excellent_rate')->parameter_value['value'])->toEqual(0.08)
        ->and(manufacturingCfParameter($scenario, 'credit_tier_distressed_limit')->parameter_value['value'])->toEqual(12500000)
        ->and(manufacturingCfParameter($scenario, 'base_demand_r1')->parameter_value['value'])->toEqual(400000)
        ->and(manufacturingCfParameter($scenario, 'warranty_cost_per_claim')->parameter_value['value'])->toEqual(150)
        ->and(manufacturingCfParameter($scenario, 'price_elasticity')->parameter_value['value'])->toEqual(-1.2)
        ->and(manufacturingCfParameter($scenario, 'rebate_rate')->parameter_value['value'])->toEqual(0.02)
        ->and(manufacturingCfParameter($scenario, 'returns_rate_on_defects')->parameter_value['value'])->toEqual(0.30)
        ->and(manufacturingCfParameter($scenario, 'base_labor_per_unit')->parameter_value['value'])->toEqual(45)
        ->and(manufacturingCfParameter($scenario, 'fixed_overhead_per_period')->parameter_value['value'])->toEqual(1500000)
        ->and(manufacturingCfParameter($scenario, 'inflation_rate')->parameter_value['value'])->toEqual(0.03)
        ->and(manufacturingCfParameter($scenario, 'inventory_raw_mat_ratio')->parameter_value['value'])->toEqual(0.15)
        ->and(manufacturingCfParameter($scenario, 'inventory_wip_ratio')->parameter_value['value'])->toEqual(0.30)
        ->and(manufacturingCfParameter($scenario, 'inventory_in_transit_ratio')->parameter_value['value'])->toEqual(0.08)
        ->and(manufacturingCfParameter($scenario, 'gross_ppe_mfg')->parameter_value['value'])->toEqual(20000000)
        ->and(manufacturingCfParameter($scenario, 'gross_ppe_tech')->parameter_value['value'])->toEqual(5000000)
        ->and(manufacturingCfParameter($scenario, 'gross_ppe_dc')->parameter_value['value'])->toEqual(15000000)
        ->and(manufacturingCfParameter($scenario, 'sl_penalty_per_unit')->parameter_value['value'])->toEqual(5)
        ->and(manufacturingCfParameter($scenario, 'sl_payment_rate')->parameter_value['value'])->toEqual(0.50)
        ->and(manufacturingCfParameter($scenario, 'excise_payment_rate')->parameter_value['value'])->toEqual(0.80)
        ->and(manufacturingCfParameter($scenario, 'starting_ar')->parameter_value['value'])->toEqual(8000000)
        ->and(manufacturingCfParameter($scenario, 'starting_ap')->parameter_value['value'])->toEqual(6000000)
        ->and(manufacturingCfParameter($scenario, 'starting_accum_depr')->parameter_value['value'])->toEqual(12000000)
        ->and(manufacturingCfParameter($scenario, 'starting_debt')->parameter_value['value'])->toEqual(25000000)
        ->and(manufacturingCfParameter($scenario, 'starting_retained')->parameter_value['value'])->toEqual(35000000)
        ->and(manufacturingCfParameter($scenario, 'rebate_payment_rate')->parameter_value['value'])->toEqual(0.70)
        ->and(manufacturingCfParameter($scenario, 'starting_inventory')->parameter_value['value'])->toEqual(8000000)
        ->and(manufacturingCfParameter($scenario, 'capex_mfg')->parameter_value['value'])->toEqual(500000)
        ->and(manufacturingCfParameter($scenario, 'capex_tech')->parameter_value['value'])->toEqual(200000)
        ->and(manufacturingCfParameter($scenario, 'capex_dc')->parameter_value['value'])->toEqual(100000)
        ->and(manufacturingCfParameter($scenario, 'borrow_repay_rate')->parameter_value['value'])->toEqual(0.25)
        ->and(manufacturingCfParameter($scenario, 'lease_payment_per_period')->parameter_value['value'])->toEqual(50000)
        ->and(manufacturingCfParameter($scenario, 'minimum_cash_buffer')->parameter_value['value'])->toEqual(1000000);
});

it('roundtrips representative string integer and float parameters', function () {
    $scenario = manufacturingCfParameterScenario();

    expect(manufacturingCfParameter($scenario, 'supplier_sup001_name')->parameter_value['value'])->toBe('China')
        ->and(manufacturingCfParameter($scenario, 'capacity_per_shift')->parameter_value['value'])->toEqual(250000)
        ->and(manufacturingCfParameter($scenario, 'overtime_premium')->parameter_value['value'])->toEqual(0.25);
});
