<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\Scenario;
use App\Services\Cfx\CfxDcfValuationService;
use App\Services\Cfx\CfxTransitionService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxDcfFeatureService(): CfxDcfValuationService
{
    return app(CfxDcfValuationService::class);
}

function cfxDcfFeatureScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxDcfFeatureCourse(): Course
{
    return Course::factory()->forScenario(cfxDcfFeatureScenario())->create([
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxDcfFeatureFirm(Course $course): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'Atlas Components',
    ]);
}

function cfxDcfFeatureQuarter(Course $course, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED_RELEASED,
        'closed_at' => now(),
        'released_at' => now(),
    ]);
}

function cfxDcfFeatureResult(CourseQuarter $quarter, Firm $firm, array $payload = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_merge([
                'cf_net_income' => 1000000.0,
                'cf_depr' => 100000.0,
                'cf_rou' => 0.0,
                'cf_lifo' => 0.0,
                'cf_ar_chg' => 0.0,
                'cf_inv_chg' => 0.0,
                'cf_prepaid_chg' => 0.0,
                'cf_ap_chg' => 0.0,
                'cf_accrued_chg' => 0.0,
                'cf_warranty_chg' => 0.0,
                'cf_def_rev_chg' => 0.0,
                'cf_excise_chg' => 0.0,
                'net_revenue' => 25000000.0,
                'operating_income' => 5000000.0,
            ], $payload),
        ]);
}

it('produces positive valuation for positive normalized cash flows', function () {
    $valuation = cfxDcfFeatureService()->computeBaselineValue([1000000.0, 1050000.0, 1100000.0]);

    expect($valuation['valuation_available'])->toBeTrue()
        ->and($valuation['baseline_value'])->toBeGreaterThan(0)
        ->and($valuation['unavailable_reason'])->toBeNull();
});

it('marks missing cash flow inputs unavailable instead of producing an absurd valuation', function () {
    $valuation = cfxDcfFeatureService()->computeBaselineValue([]);

    expect($valuation['valuation_available'])->toBeFalse()
        ->and($valuation['unavailable_reason'])->toBe('missing_usable_cash_flow')
        ->and($valuation['baseline_value'])->toBe(0.0);
});

it('rejects terminal growth greater than or equal to WACC', function () {
    cfxDcfFeatureService()->computeTerminalValue(1000000.0, 0.08, 0.08);
})->throws(InvalidArgumentException::class, 'Annual WACC must be greater than terminal growth');

it('marks negative cash flow projection unavailable and bounded', function () {
    $valuation = cfxDcfFeatureService()->computeBaselineValue([-1000000.0, -900000.0, -800000.0]);

    expect($valuation['valuation_available'])->toBeFalse()
        ->and($valuation['unavailable_reason'])->toBe('non_positive_cash_flow_base')
        ->and($valuation['baseline_value'])->toBe(0.0)
        ->and(abs($valuation['baseline_value']))->toBeLessThan(1000000000000.0);
});

it('caps high historical growth at terminal quarterly growth', function () {
    $valuation = cfxDcfFeatureService()->computeBaselineValue([1000000.0, 2000000.0, 4000000.0]);

    expect($valuation['raw_quarterly_growth_rate'])->toBeGreaterThan($valuation['terminal_growth_quarterly'])
        ->and($valuation['quarterly_growth_rate'])->toBe($valuation['terminal_growth_quarterly'])
        ->and($valuation['valuation_available'])->toBeTrue();
});

it('replaces negative historical growth with terminal quarterly growth', function () {
    $valuation = cfxDcfFeatureService()->computeBaselineValue([4000000.0, 3000000.0, 2000000.0]);

    expect($valuation['raw_quarterly_growth_rate'])->toBeLessThan(0)
        ->and($valuation['quarterly_growth_rate'])->toBe($valuation['terminal_growth_quarterly'])
        ->and($valuation['valuation_available'])->toBeTrue();
});

it('uses median of the last three quarters as projection base', function () {
    $valuation = cfxDcfFeatureService()->computeBaselineValue([1000000.0, 5000000.0, 2000000.0]);

    expect($valuation['projection_base_cash_flow'])->toBe(2000000.0)
        ->and($valuation['projected_cash_flows'][0])->toBeGreaterThan(2000000.0)
        ->and($valuation['projected_cash_flows'][0])->toBeLessThan(2100000.0);
});

it('uses a positive recent cash flow fallback when median projection base is non-positive', function () {
    $valuation = cfxDcfFeatureService()->computeBaselineValue([-500000.0, 900000.0, -100000.0]);

    expect($valuation['valuation_available'])->toBeTrue()
        ->and($valuation['baseline_value'])->toBeGreaterThan(0)
        ->and($valuation['projection_base_cash_flow'])->toBe(900000.0)
        ->and($valuation['projection_base_fallback_reason'])->toBe('recent_positive_cash_flow_fallback');
});

it('normal positive inputs produce comparable positive valuations without extreme spread', function () {
    $steady = cfxDcfFeatureService()->computeBaselineValue([1000000.0, 1050000.0, 1100000.0]);
    $volatile = cfxDcfFeatureService()->computeBaselineValue([1000000.0, 5000000.0, 1100000.0]);

    expect($steady['valuation_available'])->toBeTrue()
        ->and($volatile['valuation_available'])->toBeTrue()
        ->and($steady['baseline_value'])->toBeGreaterThan(0)
        ->and($volatile['baseline_value'])->toBeGreaterThan(0)
        ->and($volatile['baseline_value'] / $steady['baseline_value'])->toBeLessThan(2.0);
});

it('uses a documented operating proxy when primary cash flow keys are missing', function () {
    $source = cfxDcfFeatureService()->cashFlowInputFromResults([
        'operating_income' => 1250000.0,
        'net_revenue' => 20000000.0,
    ]);

    expect($source['key'])->toBe('operating_income')
        ->and($source['value'])->toBe(1250000.0)
        ->and($source['fallback_reason'])->toBe('computed_cash_flow_non_positive_viable_proxy')
        ->and($source['proxy_source'])->toEqual([
            'key' => 'operating_income',
            'value' => 1250000.0,
        ]);
});

it('uses a conservative normalized cash flow proxy when component cash flow is non-positive for a viable firm', function () {
    $source = cfxDcfFeatureService()->cashFlowInputFromResults([
        'cf_net_income' => 1000000.0,
        'cf_depr' => 100000.0,
        'cf_inv_chg' => 3000000.0,
        'is_p1_rev' => 12000000.0,
        'is_p2_rev' => 8000000.0,
    ]);

    expect($source['key'])->toBe('normalized_net_income_cash_flow')
        ->and($source['value'])->toBe(1100000.0)
        ->and($source['fallback_reason'])->toBe('computed_cash_flow_non_positive_viable_proxy');
});

it('regresses the UAT pattern where three normal positive firms all receive positive comparable baselines', function () {
    $course = cfxDcfFeatureCourse();
    $firms = collect([
        Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Firm 1']),
        Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Firm 2']),
        Firm::factory()->for($course)->create(['firm_number' => 3, 'name' => 'Firm 3']),
    ]);
    $quarters = collect(range(1, 3))->map(fn (int $quarterNumber) => cfxDcfFeatureQuarter($course, $quarterNumber));

    foreach ($quarters as $quarter) {
        cfxDcfFeatureResult($quarter, $firms[0], [
            'cf_net_income' => 900000.0,
            'cf_depr' => 150000.0,
            'cf_inv_chg' => 2500000.0,
            'is_p1_rev' => 14000000.0,
            'is_p2_rev' => 9000000.0,
        ]);

        cfxDcfFeatureResult($quarter, $firms[1], [
            'cf_net_income' => 1200000.0,
            'cf_depr' => 120000.0,
            'cf_inv_chg' => 100000.0,
        ]);

        cfxDcfFeatureResult($quarter, $firms[2], [
            'cf_net_income' => 0.0,
            'cf_depr' => 0.0,
            'operating_income' => 950000.0,
            'net_revenue' => 21000000.0,
        ]);
    }

    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    $valuations = cfxDcfFeatureService()
        ->computeAllBaselinesForCourse($course->refresh())
        ->sortBy(fn ($valuation) => $valuation->targetFirm->firm_number)
        ->values();

    expect($valuations)->toHaveCount(3);

    $baselineValues = $valuations->pluck('baseline_value')->all();

    expect($baselineValues[0])->toBeGreaterThan(0)
        ->and($baselineValues[1])->toBeGreaterThan(0)
        ->and($baselineValues[2])->toBeGreaterThan(0)
        ->and(max($baselineValues) / min($baselineValues))->toBeLessThan(10.0)
        ->and($valuations[0]->dcf_inputs_snapshot['source_engine_results'][0]['cash_flow_source']['fallback_reason'])->toBe('computed_cash_flow_non_positive_viable_proxy')
        ->and($valuations[2]->dcf_inputs_snapshot['source_engine_results'][0]['cash_flow_source']['key'])->toBe('operating_income');
});

it('persists DCF diagnostic inputs and projection details in valuation snapshot', function () {
    $course = cfxDcfFeatureCourse();
    $firm = cfxDcfFeatureFirm($course);
    $result = cfxDcfFeatureResult(cfxDcfFeatureQuarter($course), $firm);

    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    $snapshot = cfxDcfFeatureService()
        ->persistBaselineForFirm($course->refresh(), $firm)
        ->dcf_inputs_snapshot;

    expect($snapshot)->toHaveKeys([
        'source_engine_result_ids',
        'source_engine_results',
        'projected_cash_flows',
        'annual_wacc',
        'terminal_growth_annual',
        'terminal_value',
        'present_value_by_period',
        'raw_quarterly_growth_rate',
        'terminal_growth_quarterly',
        'projection_base_cash_flow',
        'projection_base_fallback_reason',
        'baseline_value',
        'valuation_available',
        'unavailable_reason',
    ])
        ->and($snapshot['source_engine_result_ids'])->toBe([$result->id])
        ->and($snapshot['source_engine_results'][0]['engine_result_id'])->toBe($result->id)
        ->and($snapshot['source_engine_results'][0]['cash_flow_source']['key'])->toBe('computed_operating_cash_flow')
        ->and($snapshot['source_engine_results'][0]['cash_flow_source']['value'])->toEqual(1100000.0)
        ->and($snapshot['source_engine_results'][0]['cash_flow_source']['fallback_reason'])->toBeNull()
        ->and($snapshot['source_engine_results'][0]['revenue_source'])->toEqual([
            'key' => 'net_revenue',
            'value' => 25000000.0,
        ])
        ->and($snapshot['source_engine_results'][0]['operating_income_source'])->toEqual([
            'key' => 'operating_income',
            'value' => 5000000.0,
        ])
        ->and($snapshot['present_value_by_period'])->not->toBeEmpty();
});
