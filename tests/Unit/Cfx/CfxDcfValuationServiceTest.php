<?php

use App\Services\Cfx\CfxDcfValuationService;
use App\Services\Cfx\CfxPhaseService;
use App\Services\Cfx\CfxScenarioConfigService;
use App\Services\Cfx\CfxTransitionService;

function cfxDcfService(): CfxDcfValuationService
{
    $scenarioConfigService = new CfxScenarioConfigService();

    return new CfxDcfValuationService(
        $scenarioConfigService,
        new CfxTransitionService(new CfxPhaseService(), $scenarioConfigService),
    );
}

function expectCfxDcfClose(float $actual, float $expected, float $tolerance = 0.000001): void
{
    expect(abs($actual - $expected))->toBeLessThan($tolerance);
}

it('converts annual WACC ten percent to quarterly WACC', function () {
    $expected = pow(1.10, 0.25) - 1.0;

    expectCfxDcfClose(cfxDcfService()->computeQuarterlyWacc(0.10), $expected);
});

it('uses zero growth for fewer than three historical cash flows', function () {
    expect(cfxDcfService()->computeAverageQuarterlyGrowthRate([100.0, 110.0]))->toBe(0.0);
});

it('computes average quarterly growth for three or more cash flows', function () {
    $expected = ((110.0 - 100.0) / 100.0 + (132.0 - 110.0) / 110.0) / 2.0;

    expectCfxDcfClose(cfxDcfService()->computeAverageQuarterlyGrowthRate([100.0, 110.0, 132.0]), $expected);
});

it('produces zero growth for flat cash flows', function () {
    expect(cfxDcfService()->computeAverageQuarterlyGrowthRate([100.0, 100.0, 100.0, 100.0]))->toBe(0.0);
});

it('projects flat cash flows with zero growth', function () {
    expect(cfxDcfService()->projectCashFlows(250.0, 0.0, 4))->toBe([250.0, 250.0, 250.0, 250.0]);
});

it('projects increasing cash flows with positive growth', function () {
    $projected = cfxDcfService()->projectCashFlows(100.0, 0.10, 3);

    expectCfxDcfClose($projected[0], 110.0);
    expectCfxDcfClose($projected[1], 121.0);
    expectCfxDcfClose($projected[2], 133.1);
});

it('computes present value of projected cash flows against a known reference', function () {
    $projected = [100.0, 100.0, 100.0, 100.0];
    $quarterlyWacc = 0.02;
    $expected = 100.0 / 1.02 + 100.0 / pow(1.02, 2) + 100.0 / pow(1.02, 3) + 100.0 / pow(1.02, 4);

    expectCfxDcfClose(cfxDcfService()->presentValueOfCashFlows($projected, $quarterlyWacc), $expected);
});

it('computes terminal value using annualized final quarterly cash flow', function () {
    $expected = (125.0 * 4.0 * 1.025) / (0.10 - 0.025);

    expectCfxDcfClose(cfxDcfService()->computeTerminalValue(125.0, 0.10, 0.025), $expected);
});

it('computes baseline value as projected cash flow PV plus terminal value PV', function () {
    $result = cfxDcfService()->computeBaselineValue([100.0, 100.0, 100.0], [
        'dcf_projection_horizon_quarters' => 8,
        'dcf_wacc_annual' => 0.10,
        'dcf_terminal_growth_rate_annual' => 0.025,
    ]);

    expectCfxDcfClose($result['baseline_value'], $result['projected_cash_flow_pv'] + $result['terminal_value_pv']);
});

it('returns safe zero metadata for empty historical cash flows', function () {
    $result = cfxDcfService()->computeBaselineValue([]);

    expect($result['baseline_value'])->toBe(0.0)
        ->and($result['historical_cash_flows'])->toBe([])
        ->and($result['projected_cash_flows'])->toBe([])
        ->and($result['terminal_value'])->toBe(0.0)
        ->and($result['projected_cash_flow_pv'])->toBe(0.0)
        ->and($result['terminal_value_pv'])->toBe(0.0);
});

it('keeps negative historical cash flow valuations finite', function () {
    $result = cfxDcfService()->computeBaselineValue([-100.0, -90.0, -80.0], [
        'dcf_projection_horizon_quarters' => 8,
    ]);

    expect(is_finite($result['baseline_value']))->toBeTrue()
        ->and(is_finite($result['terminal_value']))->toBeTrue()
        ->and(is_nan($result['baseline_value']))->toBeFalse();
});

it('throws when annual WACC is less than or equal to terminal growth', function () {
    expect(fn () => cfxDcfService()->computeTerminalValue(100.0, 0.025, 0.025))
        ->toThrow(InvalidArgumentException::class, 'Annual WACC must be greater than terminal growth');
});

it('throws for invalid horizon', function () {
    expect(fn () => cfxDcfService()->projectCashFlows(100.0, 0.0, 0))
        ->toThrow(InvalidArgumentException::class, 'DCF projection horizon must be positive.');
});

it('respects custom config horizon', function () {
    $result = cfxDcfService()->computeBaselineValue([100.0, 110.0, 121.0], [
        'dcf_projection_horizon_quarters' => 8,
    ]);

    expect($result['horizon_quarters'])->toBe(8)
        ->and($result['projected_cash_flows'])->toHaveCount(8);
});

it('changes baseline value when custom WACC changes', function () {
    $lowWacc = cfxDcfService()->computeBaselineValue([100.0, 105.0, 110.0], [
        'dcf_projection_horizon_quarters' => 8,
        'dcf_wacc_annual' => 0.08,
    ]);
    $highWacc = cfxDcfService()->computeBaselineValue([100.0, 105.0, 110.0], [
        'dcf_projection_horizon_quarters' => 8,
        'dcf_wacc_annual' => 0.16,
    ]);

    expect($lowWacc['baseline_value'])->toBeGreaterThan($highWacc['baseline_value']);
});

it('changes baseline value when custom terminal growth changes', function () {
    $lowGrowth = cfxDcfService()->computeBaselineValue([100.0, 105.0, 110.0], [
        'dcf_projection_horizon_quarters' => 8,
        'dcf_terminal_growth_rate_annual' => 0.01,
    ]);
    $highGrowth = cfxDcfService()->computeBaselineValue([100.0, 105.0, 110.0], [
        'dcf_projection_horizon_quarters' => 8,
        'dcf_terminal_growth_rate_annual' => 0.035,
    ]);

    expect($highGrowth['baseline_value'])->toBeGreaterThan($lowGrowth['baseline_value']);
});

it('returns transparent DCF inputs and components', function () {
    $result = cfxDcfService()->computeBaselineValue([100.0, 105.0, 110.0], [
        'dcf_projection_horizon_quarters' => 8,
    ]);

    expect($result)->toHaveKeys([
        'baseline_value',
        'historical_cash_flows',
        'quarterly_growth_rate',
        'projected_cash_flows',
        'annual_wacc',
        'quarterly_wacc',
        'terminal_growth_annual',
        'terminal_value',
        'projected_cash_flow_pv',
        'terminal_value_pv',
        'horizon_quarters',
    ]);
});

it('extracts historical operating cash flow from EngineResult payload data', function () {
    $cashFlow = cfxDcfService()->operatingCashFlowFromResults([
        'cf_net_income' => 500.0,
        'cf_depr' => 80.0,
        'cf_rou' => 10.0,
        'cf_lifo' => 5.0,
        'cf_ar_chg' => 40.0,
        'cf_inv_chg' => 30.0,
        'cf_prepaid_chg' => 20.0,
        'cf_ap_chg' => 25.0,
        'cf_accrued_chg' => 15.0,
        'cf_warranty_chg' => 10.0,
        'cf_def_rev_chg' => 8.0,
        'cf_excise_chg' => 7.0,
    ]);

    expect($cashFlow)->toBe(570.0);
});
