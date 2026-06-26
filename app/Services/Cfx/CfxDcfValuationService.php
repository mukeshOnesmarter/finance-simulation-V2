<?php

namespace App\Services\Cfx;

use App\Models\Course;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\IntrinsicValuation;
use DomainException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class CfxDcfValuationService
{
    private const MAX_REASONABLE_BASELINE_VALUE = 1000000000000.0;

    public function __construct(
        private readonly CfxScenarioConfigService $scenarioConfigService,
        private readonly CfxTransitionService $transitionService,
    ) {}

    public function computeQuarterlyWacc(float $annualWacc): float
    {
        if ($annualWacc <= -1.0) {
            throw new InvalidArgumentException('Annual WACC must be greater than -100%.');
        }

        return pow(1.0 + $annualWacc, 0.25) - 1.0;
    }

    /**
     * @param array<int, float|int|string> $cashFlows
     */
    public function computeAverageQuarterlyGrowthRate(array $cashFlows): float
    {
        $cashFlows = array_values(array_map(fn (mixed $cashFlow): float => (float) $cashFlow, $cashFlows));

        if (count($cashFlows) < 3) {
            return 0.0;
        }

        $growthRates = [];

        for ($index = 1; $index < count($cashFlows); $index++) {
            $previous = $cashFlows[$index - 1];

            if (abs($previous) < PHP_FLOAT_EPSILON) {
                continue;
            }

            $growthRates[] = ($cashFlows[$index] - $previous) / abs($previous);
        }

        if ($growthRates === []) {
            return 0.0;
        }

        return array_sum($growthRates) / count($growthRates);
    }

    /**
     * @return array<int, float>
     */
    public function projectCashFlows(float $lastCashFlow, float $quarterlyGrowthRate, int $horizonQuarters): array
    {
        $this->assertPositiveHorizon($horizonQuarters);

        $projected = [];

        for ($quarter = 1; $quarter <= $horizonQuarters; $quarter++) {
            $projected[] = $lastCashFlow * pow(1.0 + $quarterlyGrowthRate, $quarter);
        }

        return $projected;
    }

    /**
     * @param array<int, float|int|string> $projectedCashFlows
     */
    public function presentValueOfCashFlows(array $projectedCashFlows, float $quarterlyWacc): float
    {
        $presentValue = 0.0;

        foreach (array_values($projectedCashFlows) as $index => $cashFlow) {
            $period = $index + 1;
            $presentValue += (float) $cashFlow / pow(1.0 + $quarterlyWacc, $period);
        }

        return $presentValue;
    }

    public function computeTerminalValue(float $finalProjectedQuarterlyCashFlow, float $annualWacc, float $terminalGrowthAnnual): float
    {
        if ($annualWacc <= $terminalGrowthAnnual) {
            throw new InvalidArgumentException('Annual WACC must be greater than terminal growth for Gordon Growth valuation.');
        }

        return ($finalProjectedQuarterlyCashFlow * 4.0 * (1.0 + $terminalGrowthAnnual)) / ($annualWacc - $terminalGrowthAnnual);
    }

    public function presentValueOfTerminalValue(float $terminalValue, float $quarterlyWacc, int $horizonQuarters): float
    {
        $this->assertPositiveHorizon($horizonQuarters);

        return $terminalValue / pow(1.0 + $quarterlyWacc, $horizonQuarters);
    }

    /**
     * @param array<int, float|int|string> $historicalQuarterlyCashFlows
     * @param array<string, mixed> $config
     * @return array{
     *     baseline_value: float,
     *     historical_cash_flows: array<int, float>,
     *     quarterly_growth_rate: float,
     *     raw_quarterly_growth_rate: float,
     *     terminal_growth_quarterly: float,
     *     projection_base_cash_flow: float,
     *     projection_base_fallback_reason: string|null,
     *     projected_cash_flows: array<int, float>,
     *     annual_wacc: float,
     *     quarterly_wacc: float,
     *     terminal_growth_annual: float,
     *     terminal_value: float,
     *     projected_cash_flow_pv: float,
     *     terminal_value_pv: float,
     *     present_value_by_period: array<int, array{period: int, cash_flow: float, present_value: float}>,
     *     horizon_quarters: int,
     *     valuation_available: bool,
     *     unavailable_reason: string|null
     * }
     */
    public function computeBaselineValue(array $historicalQuarterlyCashFlows, array $config = []): array
    {
        $config = $this->scenarioConfigService->validateOrFail($config);
        $horizonQuarters = (int) $config['dcf_projection_horizon_quarters'];
        $annualWacc = (float) $config['dcf_wacc_annual'];
        $terminalGrowthAnnual = (float) $config['dcf_terminal_growth_rate_annual'];

        $this->assertPositiveHorizon($horizonQuarters);

        if ($annualWacc <= $terminalGrowthAnnual) {
            throw new InvalidArgumentException('Annual WACC must be greater than terminal growth for Gordon Growth valuation.');
        }

        $historicalCashFlows = array_values(array_map(fn (mixed $cashFlow): float => (float) $cashFlow, $historicalQuarterlyCashFlows));
        $quarterlyWacc = $this->computeQuarterlyWacc($annualWacc);

        if ($historicalCashFlows === []) {
            return $this->unavailableBaselineSnapshot('missing_usable_cash_flow', [], 0.0, 0.0, 0.0, null, [], $annualWacc, $quarterlyWacc, $terminalGrowthAnnual, $horizonQuarters);
        }

        $rawQuarterlyGrowthRate = $this->computeAverageQuarterlyGrowthRate($historicalCashFlows);
        $terminalGrowthQuarterly = $this->computeQuarterlyWacc($terminalGrowthAnnual);
        $quarterlyGrowthRate = $rawQuarterlyGrowthRate;

        if ($quarterlyGrowthRate > $terminalGrowthQuarterly || $quarterlyGrowthRate < 0.0) {
            $quarterlyGrowthRate = $terminalGrowthQuarterly;
        }

        $projectionBase = $this->medianOfLastCashFlows($historicalCashFlows, 3);
        $projectionBaseFallbackReason = null;

        if ($projectionBase <= 0.0) {
            $fallbackProjectionBase = $this->positiveProjectionBaseFallback($historicalCashFlows, 3);

            if ($fallbackProjectionBase > 0.0) {
                $projectionBase = $fallbackProjectionBase;
                $projectionBaseFallbackReason = 'recent_positive_cash_flow_fallback';
            }
        }

        $projectedCashFlows = $this->projectCashFlows($projectionBase, $quarterlyGrowthRate, $horizonQuarters);
        $presentValueByPeriod = $this->presentValueByPeriod($projectedCashFlows, $quarterlyWacc);

        if ($projectionBase <= 0.0) {
            return $this->unavailableBaselineSnapshot('non_positive_cash_flow_base', $historicalCashFlows, $rawQuarterlyGrowthRate, $quarterlyGrowthRate, $projectionBase, $projectionBaseFallbackReason, $projectedCashFlows, $annualWacc, $quarterlyWacc, $terminalGrowthAnnual, $horizonQuarters, $presentValueByPeriod);
        }

        if (collect($projectedCashFlows)->contains(fn (float $cashFlow): bool => $cashFlow <= 0.0)) {
            return $this->unavailableBaselineSnapshot('non_positive_projected_cash_flow', $historicalCashFlows, $rawQuarterlyGrowthRate, $quarterlyGrowthRate, $projectionBase, $projectionBaseFallbackReason, $projectedCashFlows, $annualWacc, $quarterlyWacc, $terminalGrowthAnnual, $horizonQuarters, $presentValueByPeriod);
        }

        $projectedCashFlowPv = $this->presentValueOfCashFlows($projectedCashFlows, $quarterlyWacc);
        $terminalValue = $this->computeTerminalValue((float) end($projectedCashFlows), $annualWacc, $terminalGrowthAnnual);
        $terminalValuePv = $this->presentValueOfTerminalValue($terminalValue, $quarterlyWacc, $horizonQuarters);
        $baselineValue = $projectedCashFlowPv + $terminalValuePv;

        if (! is_finite($baselineValue) || abs($baselineValue) > self::MAX_REASONABLE_BASELINE_VALUE) {
            return $this->unavailableBaselineSnapshot('valuation_outside_reasonable_bounds', $historicalCashFlows, $rawQuarterlyGrowthRate, $quarterlyGrowthRate, $projectionBase, $projectionBaseFallbackReason, $projectedCashFlows, $annualWacc, $quarterlyWacc, $terminalGrowthAnnual, $horizonQuarters, $presentValueByPeriod, $terminalValue, $projectedCashFlowPv, $terminalValuePv);
        }

        return [
            'baseline_value' => $baselineValue,
            'historical_cash_flows' => $historicalCashFlows,
            'quarterly_growth_rate' => $quarterlyGrowthRate,
            'raw_quarterly_growth_rate' => $rawQuarterlyGrowthRate,
            'terminal_growth_quarterly' => $terminalGrowthQuarterly,
            'projection_base_cash_flow' => $projectionBase,
            'projection_base_fallback_reason' => $projectionBaseFallbackReason,
            'projected_cash_flows' => $projectedCashFlows,
            'annual_wacc' => $annualWacc,
            'quarterly_wacc' => $quarterlyWacc,
            'terminal_growth_annual' => $terminalGrowthAnnual,
            'terminal_value' => $terminalValue,
            'projected_cash_flow_pv' => $projectedCashFlowPv,
            'terminal_value_pv' => $terminalValuePv,
            'present_value_by_period' => $presentValueByPeriod,
            'horizon_quarters' => $horizonQuarters,
            'valuation_available' => true,
            'unavailable_reason' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function computeBaselineForFirm(Course $course, Firm $firm): array
    {
        $this->assertBaselineAvailable($course, $firm);

        $engineResults = $this->engineResultsForFirm($course, $firm);
        $valuation = $this->computeBaselineValue(
            $this->historicalOperatingCashFlowsFromResults($engineResults->all()),
            $this->scenarioConfigForCourse($course),
        );

        $valuation['source_engine_result_ids'] = $engineResults->pluck('id')->values()->all();
        $valuation['source_engine_results'] = $this->sourceDiagnosticsForResults($engineResults->all());

        return $valuation;
    }

    public function persistBaselineForFirm(Course $course, Firm $firm): IntrinsicValuation
    {
        $valuation = $this->computeBaselineForFirm($course, $firm);
        $baselineValue = round((float) $valuation['baseline_value'], 2);

        return IntrinsicValuation::query()->updateOrCreate(
            [
                'course_id' => $course->id,
                'target_firm_id' => $firm->id,
            ],
            [
                'baseline_value' => $baselineValue,
                'faculty_adjustment_amount' => 0,
                'faculty_adjustment_rationale' => 'No adjustment',
                'adjusted_value' => $baselineValue,
                'dcf_inputs_snapshot' => $valuation,
                'computed_at' => now(),
            ],
        );
    }

    /**
     * @return Collection<int, IntrinsicValuation>
     */
    public function computeAllBaselinesForCourse(Course $course): Collection
    {
        $this->assertCfxCourse($course);
        $this->assertBuildDisclosureOccurred($course);

        $course->loadMissing('firms');

        return $course->firms
            ->sortBy('firm_number')
            ->values()
            ->map(fn (Firm $firm): IntrinsicValuation => $this->persistBaselineForFirm($course, $firm));
    }

    /**
     * @param EngineResult|array<string, mixed> $source
     */
    public function operatingCashFlowFromResults(EngineResult|array $source): float
    {
        return (float) $this->cashFlowInputFromResults($source)['value'];
    }

    /**
     * @param EngineResult|array<string, mixed> $source
     * @return array{key: string, value: float, fallback_reason: string|null, components: array<string, float>, proxy_source: array{key: string|null, value: float|null}}
     */
    public function cashFlowInputFromResults(EngineResult|array $source): array
    {
        $results = $source instanceof EngineResult ? ($source->results ?? []) : $source;
        $direct = $this->sourceValue($results, [
            'cf_operating_cash',
            'operating_cash_flow',
            'cash_flow_from_operations',
            'net_operating_cash_flow',
            'operating_cash',
        ]);
        $components = $this->cashFlowComponents($results);
        $componentValue = $this->componentOperatingCashFlow($results);
        $proxy = $this->operatingCashFlowProxy($results);

        if ($direct['value'] !== null) {
            if ($direct['value'] > 0.0 || $proxy['value'] === null || $proxy['value'] <= 0.0) {
                return [
                    'key' => (string) $direct['key'],
                    'value' => (float) $direct['value'],
                    'fallback_reason' => null,
                    'components' => $components,
                    'proxy_source' => $proxy,
                ];
            }

            return [
                'key' => (string) $proxy['key'],
                'value' => (float) $proxy['value'],
                'fallback_reason' => 'primary_cash_flow_non_positive_viable_proxy',
                'components' => $components,
                'proxy_source' => $proxy,
            ];
        }

        if ($componentValue > 0.0 || $proxy['value'] === null || $proxy['value'] <= 0.0) {
            return [
                'key' => 'computed_operating_cash_flow',
                'value' => $componentValue,
                'fallback_reason' => null,
                'components' => $components,
                'proxy_source' => $proxy,
            ];
        }

        return [
            'key' => (string) $proxy['key'],
            'value' => (float) $proxy['value'],
            'fallback_reason' => 'computed_cash_flow_non_positive_viable_proxy',
            'components' => $components,
            'proxy_source' => $proxy,
        ];
    }

    /**
     * @param array<string, mixed> $results
     */
    private function componentOperatingCashFlow(array $results): float
    {
        return $this->value($results, 'cf_net_income')
            + $this->value($results, 'cf_depr')
            + $this->value($results, 'cf_rou')
            + $this->value($results, 'cf_lifo')
            - $this->value($results, 'cf_ar_chg')
            - $this->value($results, 'cf_inv_chg')
            - $this->value($results, 'cf_prepaid_chg')
            + $this->value($results, 'cf_ap_chg')
            + $this->value($results, 'cf_accrued_chg')
            + $this->value($results, 'cf_warranty_chg')
            + $this->value($results, 'cf_def_rev_chg')
            + $this->value($results, 'cf_excise_chg');
    }

    /**
     * @param array<int, EngineResult|array<string, mixed>> $sources
     * @return array<int, float>
     */
    public function historicalOperatingCashFlowsFromResults(array $sources): array
    {
        return array_values(array_map(fn (EngineResult|array $source): float => $this->operatingCashFlowFromResults($source), $sources));
    }

    private function assertPositiveHorizon(int $horizonQuarters): void
    {
        if ($horizonQuarters <= 0) {
            throw new InvalidArgumentException('DCF projection horizon must be positive.');
        }
    }

    private function assertBaselineAvailable(Course $course, Firm $firm): void
    {
        $this->assertCfxCourse($course);
        $this->assertBuildDisclosureOccurred($course);

        if ($firm->course_id !== $course->id) {
            throw new DomainException('CFX intrinsic valuation target firm must belong to the course.');
        }
    }

    private function assertCfxCourse(Course $course): void
    {
        if (! $this->scenarioConfigService->isCfx($this->scenarioConfigForCourse($course))) {
            throw new DomainException('CFX intrinsic valuation is available only for CFX courses.');
        }
    }

    private function assertBuildDisclosureOccurred(Course $course): void
    {
        if (! $this->transitionService->hasBuildDisclosureOccurred($course)) {
            throw new DomainException('CFX intrinsic valuation is available only after Build Phase disclosure.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function scenarioConfigForCourse(Course $course): array
    {
        $course->loadMissing('scenario');

        return $this->scenarioConfigService->fromScenario($course->scenario);
    }

    /**
     * @return EloquentCollection<int, EngineResult>
     */
    private function engineResultsForFirm(Course $course, Firm $firm): EloquentCollection
    {
        $phaseConfig = $this->scenarioConfigService->getPhaseConfig($this->scenarioConfigForCourse($course));
        $lastAdversarialQuarter = $phaseConfig['build_phase_quarters'] + $phaseConfig['adversarial_phase_quarters'];

        return EngineResult::query()
            ->where('firm_id', $firm->id)
            ->whereHas('courseQuarter', fn ($query) => $query
                ->where('course_id', $course->id)
                ->where('quarter_number', '<=', $lastAdversarialQuarter))
            ->with('courseQuarter')
            ->get()
            ->sortBy(fn (EngineResult $result): int => (int) ($result->courseQuarter?->quarter_number ?? 0))
            ->values();
    }

    /**
     * @param array<string, mixed> $results
     */
    private function value(array $results, string $key): float
    {
        return (float) ($results[$key] ?? 0.0);
    }

    /**
     * @param array<int, float|int|string> $projectedCashFlows
     * @return array<int, array{period: int, cash_flow: float, present_value: float}>
     */
    private function presentValueByPeriod(array $projectedCashFlows, float $quarterlyWacc): array
    {
        return array_map(
            fn (mixed $cashFlow, int $index): array => [
                'period' => $index + 1,
                'cash_flow' => (float) $cashFlow,
                'present_value' => (float) $cashFlow / pow(1.0 + $quarterlyWacc, $index + 1),
            ],
            array_values($projectedCashFlows),
            array_keys(array_values($projectedCashFlows)),
        );
    }

    /**
     * @param array<int, float> $cashFlows
     */
    private function medianOfLastCashFlows(array $cashFlows, int $count): float
    {
        $lastCashFlows = array_slice($cashFlows, -$count);
        sort($lastCashFlows);

        return (float) $lastCashFlows[(int) floor(count($lastCashFlows) / 2)];
    }

    /**
     * @param array<int, float> $cashFlows
     */
    private function positiveProjectionBaseFallback(array $cashFlows, int $count): float
    {
        $positiveCashFlows = array_values(array_filter(
            array_slice($cashFlows, -$count),
            fn (float $cashFlow): bool => $cashFlow > 0.0,
        ));

        if ($positiveCashFlows === []) {
            return 0.0;
        }

        sort($positiveCashFlows);

        return (float) $positiveCashFlows[(int) floor(count($positiveCashFlows) / 2)];
    }

    /**
     * @param array<int, float> $historicalCashFlows
     * @param array<int, float> $projectedCashFlows
     * @param array<int, array{period: int, cash_flow: float, present_value: float}> $presentValueByPeriod
     * @return array<string, mixed>
     */
    private function unavailableBaselineSnapshot(
        string $reason,
        array $historicalCashFlows,
        float $rawQuarterlyGrowthRate,
        float $quarterlyGrowthRate,
        float $projectionBase,
        ?string $projectionBaseFallbackReason,
        array $projectedCashFlows,
        float $annualWacc,
        float $quarterlyWacc,
        float $terminalGrowthAnnual,
        int $horizonQuarters,
        array $presentValueByPeriod = [],
        float $terminalValue = 0.0,
        float $projectedCashFlowPv = 0.0,
        float $terminalValuePv = 0.0,
    ): array {
        return [
            'baseline_value' => 0.0,
            'historical_cash_flows' => $historicalCashFlows,
            'quarterly_growth_rate' => $quarterlyGrowthRate,
            'raw_quarterly_growth_rate' => $rawQuarterlyGrowthRate,
            'terminal_growth_quarterly' => $this->computeQuarterlyWacc($terminalGrowthAnnual),
            'projection_base_cash_flow' => $projectionBase,
            'projection_base_fallback_reason' => $projectionBaseFallbackReason,
            'projected_cash_flows' => $projectedCashFlows,
            'annual_wacc' => $annualWacc,
            'quarterly_wacc' => $quarterlyWacc,
            'terminal_growth_annual' => $terminalGrowthAnnual,
            'terminal_value' => $terminalValue,
            'projected_cash_flow_pv' => $projectedCashFlowPv,
            'terminal_value_pv' => $terminalValuePv,
            'present_value_by_period' => $presentValueByPeriod,
            'horizon_quarters' => $horizonQuarters,
            'valuation_available' => false,
            'unavailable_reason' => $reason,
        ];
    }

    /**
     * @param array<int, EngineResult> $engineResults
     * @return array<int, array<string, mixed>>
     */
    private function sourceDiagnosticsForResults(array $engineResults): array
    {
        return array_values(array_map(function (EngineResult $result): array {
            $results = $result->results ?? [];
            $cashFlowSource = $this->cashFlowInputFromResults($result);

            return [
                'engine_result_id' => $result->id,
                'quarter_number' => $result->courseQuarter?->quarter_number,
                'cash_flow_source' => $cashFlowSource,
                'revenue_source' => $this->revenueSource($results),
                'operating_income_source' => $this->sourceValue($results, ['operating_income']),
            ];
        }, $engineResults));
    }

    /**
     * @param array<string, mixed> $results
     * @return array<string, float>
     */
    private function cashFlowComponents(array $results): array
    {
        $keys = [
            'cf_net_income',
            'cf_depr',
            'cf_rou',
            'cf_lifo',
            'cf_ar_chg',
            'cf_inv_chg',
            'cf_prepaid_chg',
            'cf_ap_chg',
            'cf_accrued_chg',
            'cf_warranty_chg',
            'cf_def_rev_chg',
            'cf_excise_chg',
        ];

        return collect($keys)
            ->mapWithKeys(fn (string $key): array => [$key => $this->value($results, $key)])
            ->all();
    }

    /**
     * @param array<string, mixed> $results
     * @param array<int, string> $keys
     * @return array{key: string|null, value: float|null}
     */
    private function sourceValue(array $results, array $keys): array
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $results) && is_numeric($results[$key])) {
                return [
                    'key' => $key,
                    'value' => (float) $results[$key],
                ];
            }
        }

        return [
            'key' => null,
            'value' => null,
        ];
    }

    /**
     * @param array<string, mixed> $results
     * @return array{key: string|null, value: float|null}
     */
    private function operatingCashFlowProxy(array $results): array
    {
        $operatingIncome = $this->sourceValue($results, ['operating_income']);

        if ($operatingIncome['value'] !== null && $operatingIncome['value'] > 0.0) {
            return $operatingIncome;
        }

        $netIncome = $this->sourceValue($results, ['cf_net_income', 'net_income', 'bs_curr_ni']);
        $nonCashAddBacks = $this->value($results, 'cf_depr')
            + $this->value($results, 'cf_rou')
            + $this->value($results, 'cf_lifo');
        $normalizedCashFlow = ($netIncome['value'] ?? 0.0) + $nonCashAddBacks;

        if ($normalizedCashFlow > 0.0) {
            return [
                'key' => 'normalized_net_income_cash_flow',
                'value' => $normalizedCashFlow,
            ];
        }

        if ($netIncome['value'] !== null && $netIncome['value'] > 0.0) {
            return $netIncome;
        }

        return [
            'key' => null,
            'value' => null,
        ];
    }

    /**
     * @param array<string, mixed> $results
     * @return array{key: string|null, value: float|null}
     */
    private function revenueSource(array $results): array
    {
        $source = $this->sourceValue($results, ['net_revenue', 'revenue']);

        if ($source['value'] !== null) {
            return $source;
        }

        if (array_key_exists('is_p1_rev', $results) || array_key_exists('is_p2_rev', $results)) {
            return [
                'key' => 'is_p1_rev_plus_is_p2_rev',
                'value' => $this->value($results, 'is_p1_rev') + $this->value($results, 'is_p2_rev'),
            ];
        }

        return [
            'key' => null,
            'value' => null,
        ];
    }
}
