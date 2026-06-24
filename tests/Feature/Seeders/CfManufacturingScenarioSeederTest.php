<?php

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\ScenarioParameter;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const CF_MANUFACTURING_ENGINE = 'App\\Services\\Engines\\CorporateFinance\\ManufacturingCFEngine';

function seedCfManufacturingScenario(): Scenario
{
    test()->seed(\Database\Seeders\ProductScenarioSeeder::class);
    test()->seed(\Database\Seeders\CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

it('seeds CF and SCM products', function () {
    seedCfManufacturingScenario();

    $cfProduct = Product::where('code', ProductCode::CF->value)->firstOrFail();
    $scmProduct = Product::where('code', ProductCode::SCM->value)->firstOrFail();

    expect($cfProduct->name)->toBe('Corporate Finance')
        ->and($cfProduct->subdomain)->toBe('cf')
        ->and($cfProduct->description)->toBe('Corporate Finance simulation products')
        ->and($cfProduct->active)->toBeTrue()
        ->and($scmProduct->name)->toBe('Supply Chain Management')
        ->and($scmProduct->subdomain)->toBe('scm')
        ->and($scmProduct->description)->toBe('Supply Chain Management simulation products')
        ->and($scmProduct->active)->toBeTrue();
});

it('seeds the CF Manufacturing scenario under CF with the canonical engine', function () {
    $scenario = seedCfManufacturingScenario();

    expect($scenario->product->code)->toBe(ProductCode::CF->value)
        ->and($scenario->code)->toBe(ScenarioCode::MANUFACTURING->value)
        ->and($scenario->name)->toBe('CF Manufacturing')
        ->and($scenario->version)->toBe('1.0')
        ->and($scenario->active)->toBeTrue()
        ->and($scenario->engine_class_name)->toBe(CF_MANUFACTURING_ENGINE);
});

it('seeds required CF Manufacturing parameters', function () {
    $scenario = seedCfManufacturingScenario();

    $expectedParameters = [
        'p1_base_price' => [500, 'number'],
        'p2_base_price' => [850, 'number'],
        'carrying_cost_rate' => [0.05, 'number'],
        'supplier_sup001_name' => ['China', 'string'],
        'tax_rate' => [0.25, 'number'],
        'base_demand_r1' => [400000, 'number'],
    ];

    foreach ($expectedParameters as $key => [$value, $dataType]) {
        $parameter = ScenarioParameter::where('scenario_id', $scenario->id)
            ->where('parameter_key', $key)
            ->firstOrFail();

        expect($parameter->parameter_value)->toBeArray()
            ->and($parameter->parameter_value['value'])->toEqual($value)
            ->and($parameter->data_type)->toBe($dataType)
            ->and($parameter->description)->not->toBeEmpty();
    }
});

it('seeds decision categories in exact sort order with forecasting fields', function () {
    $scenario = seedCfManufacturingScenario();

    $categories = ScenarioDecisionCategory::where('scenario_id', $scenario->id)
        ->orderBy('sort_order')
        ->get();

    expect($categories->pluck('code')->all())->toBe([
        'forecasting',
        'sourcing',
        'pricing',
        'production',
        'marketing',
        'quality',
        'logistics',
        'notes_elections',
        'certification',
    ])->and($categories->pluck('display_name')->all())->toBe([
        'Forecasting',
        'Sourcing',
        'Pricing',
        'Production',
        'Marketing',
        'Quality',
        'Logistics',
        'Notes Elections',
        'Certification',
    ])->and($categories->pluck('sort_order')->all())->toBe([1, 2, 3, 4, 5, 6, 7, 8, 9]);

    $forecasting = $categories->firstWhere('code', 'forecasting');
    $pricing = $categories->firstWhere('code', 'pricing');
    $sourcing = $categories->firstWhere('code', 'sourcing');
    $production = $categories->firstWhere('code', 'production');
    $marketing = $categories->firstWhere('code', 'marketing');
    $quality = $categories->firstWhere('code', 'quality');
    $logistics = $categories->firstWhere('code', 'logistics');

    expect($forecasting->input_fields)->toBeArray()
        ->and($forecasting->input_fields)->toHaveKeys(['fields', 'version', 'source'])
        ->and($forecasting->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($forecasting->input_fields['source'])->toBe('phase_4_batch_2_task_80d')
        ->and(collect($forecasting->input_fields['fields'])->pluck('key')->all())->toBe([
            'forecast_p1_r1',
            'forecast_p1_r2',
            'forecast_p1_r3',
            'forecast_p2_r1',
            'forecast_p2_r2',
            'forecast_p2_r3',
            'forecast_confidence',
        ]);

    expect($pricing->input_fields)->toBeArray()
        ->and($pricing->input_fields)->toHaveKeys(['fields', 'version', 'source'])
        ->and($pricing->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($pricing->input_fields['source'])->toBe('phase_4_batch_2_task_80d')
        ->and(collect($pricing->input_fields['fields'])->pluck('key')->all())->toBe([
            'price_p1_r1',
            'price_p1_r2',
            'price_p1_r3',
            'price_p2_r1',
            'price_p2_r2',
            'price_p2_r3',
            'discount_policy',
        ]);

    expect($production->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($production->input_fields['source'])->toBe('phase_4_batch_2_task_80d')
        ->and(collect($production->input_fields['fields'])->pluck('key')->all())->toBe([
            'p1_production',
            'p2_production',
            'shifts',
            'postponed_flag',
            'postponed_pct',
        ])
        ->and($sourcing->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($sourcing->input_fields['source'])->toBe('phase_4_batch_2_task_80d')
        ->and(collect($sourcing->input_fields['fields'])->pluck('key')->all())->toBe([
            'primary_supplier',
            'primary_alloc',
            'secondary_supplier',
        ])
        ->and($quality->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($quality->input_fields['source'])->toBe('phase_4_batch_2_task_80d')
        ->and(collect($quality->input_fields['fields'])->pluck('key')->all())->toBe(['inspection_level'])
        ->and($logistics->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($logistics->input_fields['source'])->toBe('phase_4_batch_2_task_80d')
        ->and(collect($logistics->input_fields['fields'])->pluck('key')->all())->toBe(['logistics_mode']);

    expect($marketing->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($marketing->input_fields['source'])->toBe('phase_4_batch_2_task_82_5')
        ->and(collect($marketing->input_fields['fields'])->pluck('key')->all())->toBe([
            'marketing_budget_pct',
            'marketing_alloc_champions',
            'marketing_alloc_growth',
            'marketing_alloc_at_risk',
            'marketing_alloc_other',
        ]);

    $notesElections = $categories->firstWhere('code', 'notes_elections');

    expect($notesElections->input_fields)->toBeArray()
        ->and($notesElections->input_fields)->toHaveKeys(['fields', 'version', 'source'])
        ->and($notesElections->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($notesElections->input_fields['source'])->toBe('phase_4_batch_2_task_80c')
        ->and(collect($notesElections->input_fields['fields'])->pluck('key')->all())->toHaveCount(17);

    $certification = $categories->firstWhere('code', 'certification');

    expect($certification->input_fields)->toBeArray()
        ->and($certification->input_fields)->toHaveKeys(['fields', 'version', 'source'])
        ->and($certification->input_fields['fields'])->toBe([])
        ->and($certification->input_fields['version'])->toBe('1.0')
        ->and($certification->input_fields['source'])->toBe('phase_1_placeholder');
});

it('does not duplicate records when seeders are rerun', function () {
    seedCfManufacturingScenario();
    seedCfManufacturingScenario();

    $scenario = Scenario::where('code', ScenarioCode::MANUFACTURING->value)->firstOrFail();

    expect(Product::count())->toBe(2)
        ->and(Scenario::where('code', ScenarioCode::MANUFACTURING->value)->count())->toBe(1)
        ->and(ScenarioParameter::where('scenario_id', $scenario->id)->count())->toBe(118)
        ->and(ScenarioDecisionCategory::where('scenario_id', $scenario->id)->count())->toBe(9);
});


