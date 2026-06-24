<?php

use App\Services\Cfx\CfxPhaseService;
use App\Services\Cfx\CfxScenarioConfigService;

function cfxScenarioConfigService(): CfxScenarioConfigService
{
    return new CfxScenarioConfigService();
}

it('defaults include all required CFX config keys', function () {
    expect(cfxScenarioConfigService()->defaults())->toHaveKeys([
        'product_variant',
        'build_phase_quarters',
        'adversarial_phase_quarters',
        'post_bid_phase_quarters',
        'dcf_projection_horizon_quarters',
        'dcf_wacc_annual',
        'dcf_terminal_growth_rate_annual',
        'dcf_wacc_tied_to_credit_tier',
        'adversarial_proximity_weight',
        'adversarial_reasoning_weight',
        'postbid_operational_weight',
        'postbid_capital_structure_weight',
        'overall_build_weight',
        'overall_adversarial_weight',
        'overall_postbid_weight',
    ]);
});

it('defaults product variant to CF', function () {
    expect(cfxScenarioConfigService()->defaults()['product_variant'])->toBe(CfxScenarioConfigService::PRODUCT_VARIANT_CF)
        ->and(cfxScenarioConfigService()->isCf([]))->toBeTrue()
        ->and(cfxScenarioConfigService()->isCfx([]))->toBeFalse();
});

it('recognizes CFX product variant', function () {
    expect(cfxScenarioConfigService()->isCfx(['product_variant' => 'cfx']))->toBeTrue()
        ->and(cfxScenarioConfigService()->isCf(['product_variant' => 'cfx']))->toBeFalse();
});

it('recognizes CF product variant', function () {
    expect(cfxScenarioConfigService()->isCf(['product_variant' => 'cf']))->toBeTrue()
        ->and(cfxScenarioConfigService()->isCfx(['product_variant' => 'cf']))->toBeFalse();
});

it('returns the default six four three phase config', function () {
    expect(cfxScenarioConfigService()->getPhaseConfig([]))->toBe([
        'build_phase_quarters' => 6,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 3,
    ]);
});

it('normalizes custom four four two phase config', function () {
    $config = cfxScenarioConfigService()->getPhaseConfig([
        'product_variant' => 'cfx',
        'build_phase_quarters' => 4,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 2,
    ]);

    expect($config)->toBe([
        'build_phase_quarters' => 4,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 2,
    ]);
});

it('fails validation for invalid product variants', function () {
    expect(cfxScenarioConfigService()->validate(['product_variant' => 'mba']))->toHaveKey('product_variant');
});

it('fails validation for zero build phase duration', function () {
    expect(cfxScenarioConfigService()->validate(['build_phase_quarters' => 0]))->toHaveKey('build_phase_quarters');
});

it('fails validation for negative adversarial phase duration in CFX', function () {
    expect(cfxScenarioConfigService()->validate([
        'product_variant' => 'cfx',
        'adversarial_phase_quarters' => -1,
    ]))->toHaveKey('adversarial_phase_quarters');
});

it('fails validation for zero post bid phase duration in CFX', function () {
    expect(cfxScenarioConfigService()->validate([
        'product_variant' => 'cfx',
        'post_bid_phase_quarters' => 0,
    ]))->toHaveKey('post_bid_phase_quarters');
});

it('passes DCF horizon twenty', function () {
    expect(cfxScenarioConfigService()->validate(['dcf_projection_horizon_quarters' => 20]))
        ->not->toHaveKey('dcf_projection_horizon_quarters');
});

it('fails DCF horizon below eight', function () {
    expect(cfxScenarioConfigService()->validate(['dcf_projection_horizon_quarters' => 7]))
        ->toHaveKey('dcf_projection_horizon_quarters');
});

it('fails DCF horizon above forty', function () {
    expect(cfxScenarioConfigService()->validate(['dcf_projection_horizon_quarters' => 41]))
        ->toHaveKey('dcf_projection_horizon_quarters');
});

it('passes WACC point ten', function () {
    expect(cfxScenarioConfigService()->validate(['dcf_wacc_annual' => 0.10]))
        ->not->toHaveKey('dcf_wacc_annual');
});

it('fails WACC zero', function () {
    expect(cfxScenarioConfigService()->validate(['dcf_wacc_annual' => 0]))
        ->toHaveKey('dcf_wacc_annual');
});

it('fails WACC above point twenty', function () {
    expect(cfxScenarioConfigService()->validate(['dcf_wacc_annual' => 0.201]))
        ->toHaveKey('dcf_wacc_annual');
});

it('passes terminal growth point zero two five', function () {
    expect(cfxScenarioConfigService()->validate(['dcf_terminal_growth_rate_annual' => 0.025]))
        ->not->toHaveKey('dcf_terminal_growth_rate_annual');
});

it('fails terminal growth above point zero four', function () {
    expect(cfxScenarioConfigService()->validate(['dcf_terminal_growth_rate_annual' => 0.041]))
        ->toHaveKey('dcf_terminal_growth_rate_annual');
});

it('passes adversarial weights forty sixty', function () {
    expect(cfxScenarioConfigService()->validate([
        'adversarial_proximity_weight' => 0.40,
        'adversarial_reasoning_weight' => 0.60,
    ]))->not->toHaveKey('adversarial_weights');
});

it('fails adversarial weights that do not sum to one', function () {
    expect(cfxScenarioConfigService()->validate([
        'adversarial_proximity_weight' => 0.40,
        'adversarial_reasoning_weight' => 0.55,
    ]))->toHaveKey('adversarial_weights');
});

it('passes postbid weights sixty forty', function () {
    expect(cfxScenarioConfigService()->validate([
        'postbid_operational_weight' => 0.60,
        'postbid_capital_structure_weight' => 0.40,
    ]))->not->toHaveKey('postbid_weights');
});

it('fails postbid weights that do not sum to one', function () {
    expect(cfxScenarioConfigService()->validate([
        'postbid_operational_weight' => 0.70,
        'postbid_capital_structure_weight' => 0.40,
    ]))->toHaveKey('postbid_weights');
});

it('passes overall weights thirty forty thirty', function () {
    expect(cfxScenarioConfigService()->validate([
        'overall_build_weight' => 0.30,
        'overall_adversarial_weight' => 0.40,
        'overall_postbid_weight' => 0.30,
    ]))->not->toHaveKey('overall_weights');
});

it('fails overall weights that do not sum to one', function () {
    expect(cfxScenarioConfigService()->validate([
        'overall_build_weight' => 0.30,
        'overall_adversarial_weight' => 0.30,
        'overall_postbid_weight' => 0.30,
    ]))->toHaveKey('overall_weights');
});

it('allows weight sums within tolerance', function (array $config, string $groupKey) {
    expect(cfxScenarioConfigService()->validate($config))->not->toHaveKey($groupKey);
})->with([
    'adversarial 0.999' => [[
        'adversarial_proximity_weight' => 0.40,
        'adversarial_reasoning_weight' => 0.599,
    ], 'adversarial_weights'],
    'postbid 1.001' => [[
        'postbid_operational_weight' => 0.60,
        'postbid_capital_structure_weight' => 0.401,
    ], 'postbid_weights'],
    'overall 0.999' => [[
        'overall_build_weight' => 0.30,
        'overall_adversarial_weight' => 0.40,
        'overall_postbid_weight' => 0.299,
    ], 'overall_weights'],
]);

it('requires WACC tied to credit tier to be boolean', function () {
    expect(cfxScenarioConfigService()->validate(['dcf_wacc_tied_to_credit_tier' => 'false']))
        ->toHaveKey('dcf_wacc_tied_to_credit_tier');
});

it('throws clear validation exceptions when requested', function () {
    expect(fn () => cfxScenarioConfigService()->validateOrFail(['product_variant' => 'bad']))
        ->toThrow(InvalidArgumentException::class, 'Product variant must be cf or cfx.');
});

it('provides phase config consumable by CfxPhaseService', function () {
    $config = cfxScenarioConfigService()->getPhaseConfig([
        'product_variant' => 'cfx',
        'build_phase_quarters' => 4,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 2,
    ]);

    expect((new CfxPhaseService())->getPhaseForQuarter(10, $config))->toBe(CfxPhaseService::PHASE_POST_BID);
});
