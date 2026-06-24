<?php

use App\Enums\BalancedScorecardCategory;
use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Institution;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\ScenarioKpiDefinition;
use App\Models\ScenarioParameter;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('creates institutions with uuid primary keys', function () {
    $institution = Institution::factory()->create();

    expect(Str::isUuid($institution->id))->toBeTrue()
        ->and($institution->getKeyType())->toBe('string')
        ->and($institution->getIncrementing())->toBeFalse()
        ->and($institution->timezone)->toBe('UTC')
        ->and($institution->default_currency)->toBe('USD')
        ->and($institution->active)->toBeTrue();
});

it('attaches users to institutions through the user_institutions pivot', function () {
    $user = User::factory()->create();
    $institution = Institution::factory()->create();

    $user->institutions()->attach($institution->id, [
        'role_at_institution' => 'faculty',
        'department' => 'Finance',
        'designation' => 'Professor',
        'joined_at' => now(),
    ]);

    expect($user->institutions()->first()->is($institution))->toBeTrue()
        ->and($institution->users()->first()->is($user))->toBeTrue()
        ->and($user->institutions()->first()->pivot->role_at_institution)->toBe('faculty');

    $this->assertDatabaseHas('user_institutions', [
        'user_id' => $user->id,
        'institution_id' => $institution->id,
        'role_at_institution' => 'faculty',
    ]);
});

it('relates products and scenarios', function () {
    $product = Product::factory()->create([
        'code' => ProductCode::CF->value,
        'subdomain' => 'cf',
    ]);
    $scenario = Scenario::factory()->for($product)->create([
        'code' => ScenarioCode::MANUFACTURING->value,
    ]);

    expect($product->scenarios)->toHaveCount(1)
        ->and($product->scenarios->first()->is($scenario))->toBeTrue()
        ->and($scenario->product->is($product))->toBeTrue();
});

it('relates scenarios to parameters kpi definitions and decision categories', function () {
    $scenario = Scenario::factory()->create();

    $parameter = ScenarioParameter::create([
        'scenario_id' => $scenario->id,
        'parameter_key' => 'starting_cash',
        'parameter_value' => ['amount' => 1000000, 'currency' => 'USD'],
        'data_type' => 'money',
        'description' => 'Initial cash balance.',
    ]);

    $kpiDefinition = ScenarioKpiDefinition::create([
        'scenario_id' => $scenario->id,
        'code' => 'roe',
        'display_name' => 'Return on Equity',
        'balanced_scorecard_category' => BalancedScorecardCategory::FINANCIAL->value,
        'calculation_formula' => 'net_income / equity',
        'display_format' => 'percent',
        'weight_in_composite' => 0.25,
        'sort_order' => 1,
        'tooltip_text' => 'Measures profitability against equity.',
        'active' => true,
    ]);

    $decisionCategory = ScenarioDecisionCategory::create([
        'scenario_id' => $scenario->id,
        'code' => 'capital_budgeting',
        'display_name' => 'Capital Budgeting',
        'sort_order' => 1,
        'input_fields' => [
            ['key' => 'capex', 'type' => 'number'],
        ],
    ]);

    expect($scenario->parameters)->toHaveCount(1)
        ->and($scenario->parameters->first()->is($parameter))->toBeTrue()
        ->and($parameter->scenario->is($scenario))->toBeTrue()
        ->and($scenario->kpiDefinitions)->toHaveCount(1)
        ->and($scenario->kpiDefinitions->first()->is($kpiDefinition))->toBeTrue()
        ->and($kpiDefinition->scenario->is($scenario))->toBeTrue()
        ->and($scenario->decisionCategories)->toHaveCount(1)
        ->and($scenario->decisionCategories->first()->is($decisionCategory))->toBeTrue()
        ->and($decisionCategory->scenario->is($scenario))->toBeTrue();
});

it('casts scenario parameter values to arrays', function () {
    $parameter = ScenarioParameter::create([
        'scenario_id' => Scenario::factory()->create()->id,
        'parameter_key' => 'working_capital_policy',
        'parameter_value' => ['minimum_cash_ratio' => 0.15],
        'data_type' => 'object',
    ]);

    expect($parameter->fresh()->parameter_value)->toBeArray()
        ->and($parameter->fresh()->parameter_value['minimum_cash_ratio'])->toBe(0.15);
});

it('casts scenario decision category input fields to arrays', function () {
    $decisionCategory = ScenarioDecisionCategory::create([
        'scenario_id' => Scenario::factory()->create()->id,
        'code' => 'pricing',
        'display_name' => 'Pricing',
        'input_fields' => [
            ['key' => 'price', 'type' => 'currency'],
        ],
    ]);

    expect($decisionCategory->fresh()->input_fields)->toBeArray()
        ->and($decisionCategory->fresh()->input_fields[0]['key'])->toBe('price');
});

it('enforces unique product codes', function () {
    Product::factory()->create([
        'code' => ProductCode::SCM->value,
        'subdomain' => 'scm',
    ]);

    expect(fn () => Product::factory()->create([
        'code' => ProductCode::SCM->value,
        'subdomain' => 'scm-copy',
    ]))->toThrow(QueryException::class);
});

it('enforces unique scenario codes per product', function () {
    $product = Product::factory()->create();

    Scenario::factory()->for($product)->create([
        'code' => ScenarioCode::SERVICES->value,
    ]);

    expect(fn () => Scenario::factory()->for($product)->create([
        'code' => ScenarioCode::SERVICES->value,
    ]))->toThrow(QueryException::class);
});

it('enforces unique scenario parameter keys per scenario', function () {
    $scenario = Scenario::factory()->create();

    ScenarioParameter::create([
        'scenario_id' => $scenario->id,
        'parameter_key' => 'market_growth',
        'parameter_value' => ['value' => 0.05],
        'data_type' => 'decimal',
    ]);

    expect(fn () => ScenarioParameter::create([
        'scenario_id' => $scenario->id,
        'parameter_key' => 'market_growth',
        'parameter_value' => ['value' => 0.07],
        'data_type' => 'decimal',
    ]))->toThrow(QueryException::class);
});
