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
     *     projected_cash_flows: array<int, float>,
     *     annual_wacc: float,
     *     quarterly_wacc: float,
     *     terminal_growth_annual: float,
     *     terminal_value: float,
     *     projected_cash_flow_pv: float,
     *     terminal_value_pv: float,
     *     horizon_quarters: int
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
            return [
                'baseline_value' => 0.0,
                'historical_cash_flows' => [],
                'quarterly_growth_rate' => 0.0,
                'projected_cash_flows' => [],
                'annual_wacc' => $annualWacc,
                'quarterly_wacc' => $quarterlyWacc,
                'terminal_growth_annual' => $terminalGrowthAnnual,
                'terminal_value' => 0.0,
                'projected_cash_flow_pv' => 0.0,
                'terminal_value_pv' => 0.0,
                'horizon_quarters' => $horizonQuarters,
            ];
        }

        $quarterlyGrowthRate = $this->computeAverageQuarterlyGrowthRate($historicalCashFlows);
        $projectedCashFlows = $this->projectCashFlows((float) end($historicalCashFlows), $quarterlyGrowthRate, $horizonQuarters);
        $projectedCashFlowPv = $this->presentValueOfCashFlows($projectedCashFlows, $quarterlyWacc);
        $terminalValue = $this->computeTerminalValue((float) end($projectedCashFlows), $annualWacc, $terminalGrowthAnnual);
        $terminalValuePv = $this->presentValueOfTerminalValue($terminalValue, $quarterlyWacc, $horizonQuarters);

        return [
            'baseline_value' => $projectedCashFlowPv + $terminalValuePv,
            'historical_cash_flows' => $historicalCashFlows,
            'quarterly_growth_rate' => $quarterlyGrowthRate,
            'projected_cash_flows' => $projectedCashFlows,
            'annual_wacc' => $annualWacc,
            'quarterly_wacc' => $quarterlyWacc,
            'terminal_growth_annual' => $terminalGrowthAnnual,
            'terminal_value' => $terminalValue,
            'projected_cash_flow_pv' => $projectedCashFlowPv,
            'terminal_value_pv' => $terminalValuePv,
            'horizon_quarters' => $horizonQuarters,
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
        $results = $source instanceof EngineResult ? ($source->results ?? []) : $source;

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
}
