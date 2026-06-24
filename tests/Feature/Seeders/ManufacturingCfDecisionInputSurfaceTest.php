<?php

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function manufacturingCfDecisionInputScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

function manufacturingCfDecisionCategory(Scenario $scenario, string $code): ScenarioDecisionCategory
{
    return ScenarioDecisionCategory::query()
        ->where('scenario_id', $scenario->id)
        ->where('code', $code)
        ->firstOrFail();
}

function manufacturingCfDecisionFields(Scenario $scenario, string $code): array
{
    return manufacturingCfDecisionCategory($scenario, $code)->input_fields['fields'];
}

function manufacturingCfDecisionField(Scenario $scenario, string $code, string $key): array
{
    return collect(manufacturingCfDecisionFields($scenario, $code))
        ->firstWhere('key', $key);
}

it('defines the forecasting and pricing regional input surfaces for engine consumption', function () {
    $scenario = manufacturingCfDecisionInputScenario();

    $forecasting = manufacturingCfDecisionCategory($scenario, 'forecasting');
    $pricing = manufacturingCfDecisionCategory($scenario, 'pricing');

    expect(collect($forecasting->input_fields['fields'])->pluck('key')->all())->toBe([
        'forecast_p1_r1',
        'forecast_p1_r2',
        'forecast_p1_r3',
        'forecast_p2_r1',
        'forecast_p2_r2',
        'forecast_p2_r3',
        'forecast_confidence',
    ])->and($forecasting->input_fields['fields'])->toHaveCount(7)
        ->and(collect($pricing->input_fields['fields'])->pluck('key')->all())->toBe([
            'price_p1_r1',
            'price_p1_r2',
            'price_p1_r3',
            'price_p2_r1',
            'price_p2_r2',
            'price_p2_r3',
            'discount_policy',
        ])
        ->and($pricing->input_fields['fields'])->toHaveCount(7);

    foreach (['price_p1_r1', 'price_p1_r2', 'price_p1_r3'] as $key) {
        expect(manufacturingCfDecisionField($scenario, 'pricing', $key)['default_from_parameter'])
            ->toBe('p1_base_price');
    }

    foreach (['price_p2_r1', 'price_p2_r2', 'price_p2_r3'] as $key) {
        expect(manufacturingCfDecisionField($scenario, 'pricing', $key)['default_from_parameter'])
            ->toBe('p2_base_price');
    }
});

it('defines production sourcing quality and logistics input surfaces', function () {
    $scenario = manufacturingCfDecisionInputScenario();

    $productionFields = manufacturingCfDecisionFields($scenario, 'production');
    $sourcingFields = manufacturingCfDecisionFields($scenario, 'sourcing');
    $qualityFields = manufacturingCfDecisionFields($scenario, 'quality');
    $logisticsFields = manufacturingCfDecisionFields($scenario, 'logistics');

    expect(collect($productionFields)->pluck('key')->all())->toBe([
        'p1_production',
        'p2_production',
        'shifts',
        'postponed_flag',
        'postponed_pct',
    ])->and($productionFields)->toHaveCount(5)
        ->and(collect($productionFields)->pluck('type', 'key')->all())->toMatchArray([
            'p1_production' => 'number',
            'p2_production' => 'number',
            'shifts' => 'number',
            'postponed_flag' => 'dropdown',
            'postponed_pct' => 'number',
        ]);

    $shifts = manufacturingCfDecisionField($scenario, 'production', 'shifts');

    expect($shifts['validation']['min'])->toBe(1)
        ->and($shifts['validation']['max'])->toBe(3)
        ->and($shifts['default'])->toBe(1)
        ->and($sourcingFields)->toHaveCount(3)
        ->and(manufacturingCfDecisionField($scenario, 'sourcing', 'primary_supplier')['allowed_values'])->toBe([
            'SUP001',
            'SUP002',
            'SUP003',
            'SUP004',
            'SUP005',
            'SUP006',
        ])
        ->and(manufacturingCfDecisionField($scenario, 'sourcing', 'secondary_supplier')['allowed_values'])->toBe([
            'NONE',
            'SUP001',
            'SUP002',
            'SUP003',
            'SUP004',
            'SUP005',
            'SUP006',
        ])
        ->and(manufacturingCfDecisionField($scenario, 'sourcing', 'primary_alloc')['validation']['min'])->toBe(0.5)
        ->and(manufacturingCfDecisionField($scenario, 'sourcing', 'primary_alloc')['validation']['max'])->toEqual(1.0)
        ->and(manufacturingCfDecisionField($scenario, 'sourcing', 'primary_alloc')['default'])->toEqual(1.0)
        ->and($qualityFields)->toHaveCount(1)
        ->and(manufacturingCfDecisionField($scenario, 'quality', 'inspection_level')['allowed_values'])->toBe(['NONE', 'BASIC', 'FULL'])
        ->and($logisticsFields)->toHaveCount(1)
        ->and(manufacturingCfDecisionField($scenario, 'logistics', 'logistics_mode')['allowed_values'])->toBe(['STANDARD', 'EXPRESS', 'AIR']);
});

it('defines the marketing input surface for engine consumption', function () {
    $scenario = manufacturingCfDecisionInputScenario();

    $marketingFields = manufacturingCfDecisionFields($scenario, 'marketing');

    expect(collect($marketingFields)->pluck('key')->all())->toBe([
        'marketing_budget_pct',
        'marketing_alloc_champions',
        'marketing_alloc_growth',
        'marketing_alloc_at_risk',
        'marketing_alloc_other',
    ])->and($marketingFields)->toHaveCount(5);

    $budget = manufacturingCfDecisionField($scenario, 'marketing', 'marketing_budget_pct');

    expect($budget['validation']['min'])->toBe(0)
        ->and($budget['validation']['max'])->toEqual(0.20)
        ->and($budget['default'])->toEqual(0.05);

    $allocationDefaults = [
        'marketing_alloc_champions' => 0.50,
        'marketing_alloc_growth' => 0.30,
        'marketing_alloc_at_risk' => 0.15,
        'marketing_alloc_other' => 0.05,
    ];

    foreach ($allocationDefaults as $key => $default) {
        $field = manufacturingCfDecisionField($scenario, 'marketing', $key);

        expect($field['default'])->toEqual($default)
            ->and($field['validation']['min'])->toBe(0)
            ->and($field['validation']['max'])->toEqual(1.0);
    }
});

it('preserves category count notes elections metadata and engine input version markers', function () {
    $scenario = manufacturingCfDecisionInputScenario();

    $categories = ScenarioDecisionCategory::query()
        ->where('scenario_id', $scenario->id)
        ->get();

    expect($categories)->toHaveCount(9);

    foreach (['forecasting', 'pricing', 'production', 'sourcing', 'quality', 'logistics'] as $code) {
        $category = $categories->firstWhere('code', $code);

        expect($category->input_fields['version'])->toBe('phase_4_batch_2')
            ->and($category->input_fields['source'])->toBe('phase_4_batch_2_task_80d');
    }

    $marketing = $categories->firstWhere('code', 'marketing');

    expect($marketing->input_fields['fields'])->toHaveCount(5)
        ->and($marketing->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($marketing->input_fields['source'])->toBe('phase_4_batch_2_task_82_5');

    $notesElections = $categories->firstWhere('code', 'notes_elections');

    expect($notesElections->input_fields['fields'])->toHaveCount(17)
        ->and($notesElections->input_fields['version'])->toBe('phase_4_batch_2')
        ->and($notesElections->input_fields['source'])->toBe('phase_4_batch_2_task_80c');

    $certification = $categories->firstWhere('code', 'certification');

    expect($certification->input_fields['fields'])->toBe([])
        ->and($certification->input_fields['version'])->toBe('1.0')
        ->and($certification->input_fields['source'])->toBe('phase_1_placeholder');
});
