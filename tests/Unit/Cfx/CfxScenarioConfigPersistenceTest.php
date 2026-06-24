<?php

use App\Models\Scenario;
use App\Models\ScenarioParameter;
use App\Services\Cfx\CfxPhaseService;
use App\Services\Cfx\CfxScenarioConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

function cfxScenarioPersistenceService(): CfxScenarioConfigService
{
    return new CfxScenarioConfigService();
}

function cfxScenarioForPersistence(): Scenario
{
    return Scenario::factory()->create();
}

function cfxScenarioStoredConfig(Scenario $scenario): array
{
    return ScenarioParameter::query()
        ->where('scenario_id', $scenario->id)
        ->where('parameter_key', 'cfx_config')
        ->firstOrFail()
        ->parameter_value;
}

it('returns defaults for an existing scenario with no CFX config', function () {
    $scenario = cfxScenarioForPersistence();

    expect(cfxScenarioPersistenceService()->fromScenario($scenario))
        ->toBe(cfxScenarioPersistenceService()->defaults());
});

it('treats an existing scenario with no CFX config as CF', function () {
    $scenario = cfxScenarioForPersistence();

    expect(cfxScenarioPersistenceService()->getProductVariantForScenario($scenario))
        ->toBe(CfxScenarioConfigService::PRODUCT_VARIANT_CF);
});

it('persists product variant cfx', function () {
    $scenario = cfxScenarioForPersistence();

    cfxScenarioPersistenceService()->persistForScenario($scenario, ['product_variant' => 'cfx']);

    expect(cfxScenarioPersistenceService()->fromScenario($scenario)['product_variant'])
        ->toBe(CfxScenarioConfigService::PRODUCT_VARIANT_CFX);
});

it('persists custom phase durations four four two', function () {
    $scenario = cfxScenarioForPersistence();

    cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'build_phase_quarters' => 4,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 2,
    ]);

    expect(cfxScenarioPersistenceService()->getPhaseConfigForScenario($scenario))->toBe([
        'build_phase_quarters' => 4,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 2,
    ]);
});

it('returns phase config that works with CfxPhaseService', function () {
    $scenario = cfxScenarioForPersistence();

    cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'build_phase_quarters' => 4,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 2,
    ]);

    $phaseConfig = cfxScenarioPersistenceService()->getPhaseConfigForScenario($scenario);

    expect((new CfxPhaseService())->getPhaseForQuarter(10, $phaseConfig))->toBe(CfxPhaseService::PHASE_POST_BID);
});

it('persists DCF configuration', function () {
    $scenario = cfxScenarioForPersistence();

    cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'dcf_projection_horizon_quarters' => 24,
        'dcf_wacc_annual' => 0.12,
        'dcf_terminal_growth_rate_annual' => 0.03,
        'dcf_wacc_tied_to_credit_tier' => true,
    ]);

    expect(cfxScenarioPersistenceService()->fromScenario($scenario))
        ->toMatchArray([
            'dcf_projection_horizon_quarters' => 24,
            'dcf_wacc_annual' => 0.12,
            'dcf_terminal_growth_rate_annual' => 0.03,
            'dcf_wacc_tied_to_credit_tier' => true,
        ]);
});

it('persists adversarial weights', function () {
    $scenario = cfxScenarioForPersistence();

    cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'adversarial_proximity_weight' => 0.40,
        'adversarial_reasoning_weight' => 0.60,
    ]);

    expect(cfxScenarioPersistenceService()->fromScenario($scenario))
        ->toMatchArray([
            'adversarial_proximity_weight' => 0.40,
            'adversarial_reasoning_weight' => 0.60,
        ]);
});

it('persists postbid weights', function () {
    $scenario = cfxScenarioForPersistence();

    cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'postbid_operational_weight' => 0.60,
        'postbid_capital_structure_weight' => 0.40,
    ]);

    expect(cfxScenarioPersistenceService()->fromScenario($scenario))
        ->toMatchArray([
            'postbid_operational_weight' => 0.60,
            'postbid_capital_structure_weight' => 0.40,
        ]);
});

it('persists overall weights', function () {
    $scenario = cfxScenarioForPersistence();

    cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'overall_build_weight' => 0.30,
        'overall_adversarial_weight' => 0.40,
        'overall_postbid_weight' => 0.30,
    ]);

    expect(cfxScenarioPersistenceService()->fromScenario($scenario))
        ->toMatchArray([
            'overall_build_weight' => 0.30,
            'overall_adversarial_weight' => 0.40,
            'overall_postbid_weight' => 0.30,
        ]);
});

it('rejects invalid weight sums and does not persist them', function () {
    $scenario = cfxScenarioForPersistence();
    cfxScenarioPersistenceService()->persistForScenario($scenario, ['product_variant' => 'cfx']);
    $originalConfig = cfxScenarioStoredConfig($scenario);

    expect(fn () => cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'adversarial_proximity_weight' => 0.40,
        'adversarial_reasoning_weight' => 0.55,
    ]))->toThrow(InvalidArgumentException::class);

    expect(cfxScenarioStoredConfig($scenario))->toBe($originalConfig);
});

it('rejects invalid DCF ranges and does not persist them', function () {
    $scenario = cfxScenarioForPersistence();
    cfxScenarioPersistenceService()->persistForScenario($scenario, ['product_variant' => 'cfx']);
    $originalConfig = cfxScenarioStoredConfig($scenario);

    expect(fn () => cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'dcf_wacc_annual' => 0.21,
    ]))->toThrow(InvalidArgumentException::class);

    expect(cfxScenarioStoredConfig($scenario))->toBe($originalConfig);
});

it('rejects invalid phase durations and does not persist them', function () {
    $scenario = cfxScenarioForPersistence();
    cfxScenarioPersistenceService()->persistForScenario($scenario, ['product_variant' => 'cfx']);
    $originalConfig = cfxScenarioStoredConfig($scenario);

    expect(fn () => cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'post_bid_phase_quarters' => 0,
    ]))->toThrow(InvalidArgumentException::class);

    expect(cfxScenarioStoredConfig($scenario))->toBe($originalConfig);
});

it('merges partial config with defaults before persistence', function () {
    $scenario = cfxScenarioForPersistence();

    cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'dcf_wacc_annual' => 0.12,
    ]);

    expect(cfxScenarioPersistenceService()->fromScenario($scenario))
        ->toMatchArray([
            'product_variant' => 'cfx',
            'build_phase_quarters' => 6,
            'adversarial_phase_quarters' => 4,
            'post_bid_phase_quarters' => 3,
            'dcf_wacc_annual' => 0.12,
            'overall_build_weight' => 0.30,
        ]);
});

it('persists config across model refresh', function () {
    $scenario = cfxScenarioForPersistence();

    cfxScenarioPersistenceService()->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'build_phase_quarters' => 4,
    ]);

    expect(cfxScenarioPersistenceService()->fromScenario($scenario->refresh()))
        ->toMatchArray([
            'product_variant' => 'cfx',
            'build_phase_quarters' => 4,
        ]);
});
