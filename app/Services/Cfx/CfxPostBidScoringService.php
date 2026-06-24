<?php

namespace App\Services\Cfx;

use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CfxPostBidScore;
use App\Models\EngineResult;
use App\Models\Firm;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class CfxPostBidScoringService
{
    private const DEFAULT_MINIMUM_CASH_BUFFER = 1000000.0;

    public function __construct(
        private readonly CfxScenarioConfigService $scenarioConfigService,
        private readonly CfxPhaseService $phaseService,
    ) {}

    /**
     * @return array{
     *     capital_structure_score: float,
     *     current_ratio_score: float,
     *     debt_to_equity_score: float,
     *     interest_coverage_score: float,
     *     operating_margin_score: float,
     *     cash_coverage_score: float,
     *     metrics: array<string, float|null>
     * }
     */
    public function computeCapitalStructureScore(array $metrics, array $config = []): array
    {
        $minimumCashBuffer = (float) ($config['minimum_cash_buffer'] ?? self::DEFAULT_MINIMUM_CASH_BUFFER);

        $componentScores = [
            'current_ratio_score' => $this->normalizeCurrentRatio($this->nullableFloat($metrics['current_ratio'] ?? null)),
            'debt_to_equity_score' => $this->normalizeDebtToEquity($this->nullableFloat($metrics['debt_to_equity'] ?? null)),
            'interest_coverage_score' => $this->normalizeInterestCoverage($this->nullableFloat($metrics['interest_coverage'] ?? null)),
            'operating_margin_score' => $this->normalizeOperatingMargin($this->nullableFloat($metrics['operating_margin'] ?? null)),
            'cash_coverage_score' => $this->normalizeCashCoverage($this->nullableFloat($metrics['cash'] ?? null), $minimumCashBuffer),
        ];

        return array_merge($componentScores, [
            'capital_structure_score' => array_sum($componentScores) / count($componentScores),
            'metrics' => [
                'current_ratio' => $this->nullableFloat($metrics['current_ratio'] ?? null),
                'debt_to_equity' => $this->nullableFloat($metrics['debt_to_equity'] ?? null),
                'interest_coverage' => $this->nullableFloat($metrics['interest_coverage'] ?? null),
                'operating_margin' => $this->nullableFloat($metrics['operating_margin'] ?? null),
                'cash' => $this->nullableFloat($metrics['cash'] ?? null),
                'minimum_cash_buffer' => $minimumCashBuffer,
            ],
        ]);
    }

    public function scoreFirmCapitalStructure(Course $course, CourseQuarter $quarter, Firm $firm): CfxPostBidScore
    {
        $this->assertScoringAvailable($course, $quarter, $firm);

        $engineResult = $this->engineResultForFirmQuarter($quarter, $firm);
        $metrics = $engineResult === null
            ? $this->emptyMetrics()
            : $this->extractCapitalStructureMetrics($engineResult->results ?? []);
        $score = $this->computeCapitalStructureScore($metrics);

        return CfxPostBidScore::query()->updateOrCreate(
            [
                'course_id' => $course->id,
                'course_quarter_id' => $quarter->id,
                'firm_id' => $firm->id,
            ],
            [
                'operational_score' => null,
                'capital_structure_score' => round($score['capital_structure_score'], 4),
                'composite_score' => null,
                'current_ratio_score' => round($score['current_ratio_score'], 4),
                'debt_to_equity_score' => round($score['debt_to_equity_score'], 4),
                'interest_coverage_score' => round($score['interest_coverage_score'], 4),
                'operating_margin_score' => round($score['operating_margin_score'], 4),
                'cash_coverage_score' => round($score['cash_coverage_score'], 4),
                'score_inputs' => [
                    'source_engine_result_id' => $engineResult?->id,
                    'missing_engine_result' => $engineResult === null,
                    'metrics' => $score['metrics'],
                    'components' => [
                        'current_ratio_score' => round($score['current_ratio_score'], 4),
                        'debt_to_equity_score' => round($score['debt_to_equity_score'], 4),
                        'interest_coverage_score' => round($score['interest_coverage_score'], 4),
                        'operating_margin_score' => round($score['operating_margin_score'], 4),
                        'cash_coverage_score' => round($score['cash_coverage_score'], 4),
                    ],
                ],
                'computed_at' => now(),
            ],
        )->refresh();
    }

    /**
     * @return Collection<int, CfxPostBidScore>
     */
    public function scoreAllFirmsForQuarter(Course $course, CourseQuarter $quarter): Collection
    {
        $this->assertCfxPostBidQuarter($course, $quarter);

        return Firm::query()
            ->where('course_id', $course->id)
            ->orderBy('firm_number')
            ->get()
            ->map(fn (Firm $firm): CfxPostBidScore => $this->scoreFirmCapitalStructure($course, $quarter, $firm));
    }

    /**
     * @return array{
     *     operational_score: float,
     *     net_margin_score: float,
     *     revenue_growth_score: float,
     *     current_ratio_score: float,
     *     cash_stability_score: float,
     *     metrics: array<string, float|null>
     * }
     */
    public function computeOperationalScore(array $metrics, array $config = []): array
    {
        $minimumCashBuffer = (float) ($config['minimum_cash_buffer'] ?? self::DEFAULT_MINIMUM_CASH_BUFFER);

        $componentScores = [
            'net_margin_score' => $this->normalizeNetMargin($this->nullableFloat($metrics['net_margin'] ?? null)),
            'revenue_growth_score' => $this->normalizeRevenueGrowth($this->nullableFloat($metrics['revenue_growth'] ?? null)),
            'current_ratio_score' => $this->normalizeCurrentRatio($this->nullableFloat($metrics['current_ratio'] ?? null)),
            'cash_stability_score' => $this->normalizeCashCoverage($this->nullableFloat($metrics['cash'] ?? null), $minimumCashBuffer),
        ];

        return array_merge($componentScores, [
            'operational_score' => ($componentScores['revenue_growth_score'] * 0.30)
                + ($componentScores['net_margin_score'] * 0.30)
                + ($componentScores['current_ratio_score'] * 0.20)
                + ($componentScores['cash_stability_score'] * 0.20),
            'metrics' => [
                'operating_margin' => $this->nullableFloat($metrics['operating_margin'] ?? null),
                'net_margin' => $this->nullableFloat($metrics['net_margin'] ?? null),
                'revenue_growth' => $this->nullableFloat($metrics['revenue_growth'] ?? null),
                'roa' => $this->nullableFloat($metrics['roa'] ?? null),
                'current_ratio' => $this->nullableFloat($metrics['current_ratio'] ?? null),
                'cash' => $this->nullableFloat($metrics['cash'] ?? null),
                'minimum_cash_buffer' => $minimumCashBuffer,
            ],
        ]);
    }

    public function computePostBidCompositeScore(float $operationalScore, float $capitalStructureScore, array $config = []): float
    {
        $config = $this->scenarioConfigService->validateOrFail($config);

        return ((float) $config['postbid_operational_weight'] * $operationalScore)
            + ((float) $config['postbid_capital_structure_weight'] * $capitalStructureScore);
    }

    public function scoreFirmPostBidComposite(Course $course, CourseQuarter $quarter, Firm $firm): CfxPostBidScore
    {
        $this->assertScoringAvailable($course, $quarter, $firm);

        $score = CfxPostBidScore::query()
            ->where('course_id', $course->id)
            ->where('course_quarter_id', $quarter->id)
            ->where('firm_id', $firm->id)
            ->first();

        if ($score === null || $score->capital_structure_score === null) {
            $score = $this->scoreFirmCapitalStructure($course, $quarter, $firm);
        }

        $engineResult = $this->engineResultForFirmQuarter($quarter, $firm);
        $operationalMetrics = $engineResult === null
            ? $this->emptyOperationalMetrics()
            : $this->extractOperationalMetrics($engineResult->results ?? []);
        $operationalScore = $this->computeOperationalScore($operationalMetrics);
        $weights = $this->getPostBidWeightsForCourse($course);
        $compositeScore = $this->computePostBidCompositeScore(
            $operationalScore['operational_score'],
            (float) ($score->capital_structure_score ?? 0),
            [
                'postbid_operational_weight' => $weights['operational_weight'],
                'postbid_capital_structure_weight' => $weights['capital_structure_weight'],
            ],
        );

        $scoreInputs = $score->score_inputs ?? [];
        $scoreInputs['operational_metrics'] = $operationalScore['metrics'];
        $scoreInputs['operational_components'] = [
            'net_margin_score' => round($operationalScore['net_margin_score'], 4),
            'revenue_growth_score' => round($operationalScore['revenue_growth_score'], 4),
            'current_ratio_score' => round($operationalScore['current_ratio_score'], 4),
            'cash_stability_score' => round($operationalScore['cash_stability_score'], 4),
        ];
        $scoreInputs['postbid_weights'] = $weights;
        $scoreInputs['postbid_source_engine_result_id'] = $engineResult?->id;
        $scoreInputs['postbid_missing_engine_result'] = $engineResult === null;

        $score->forceFill([
            'operational_score' => round($operationalScore['operational_score'], 4),
            'composite_score' => round($compositeScore, 4),
            'score_inputs' => $scoreInputs,
            'computed_at' => now(),
        ])->save();

        return $score->refresh();
    }

    /**
     * @return Collection<int, CfxPostBidScore>
     */
    public function scoreAllPostBidCompositesForQuarter(Course $course, CourseQuarter $quarter): Collection
    {
        $this->assertCfxPostBidQuarter($course, $quarter);

        return Firm::query()
            ->where('course_id', $course->id)
            ->orderBy('firm_number')
            ->get()
            ->map(fn (Firm $firm): CfxPostBidScore => $this->scoreFirmPostBidComposite($course, $quarter, $firm));
    }

    /**
     * @return array{
     *     operating_margin: float|null,
     *     net_margin: float|null,
     *     revenue_growth: float|null,
     *     roa: float|null,
     *     current_ratio: float|null,
     *     cash: float|null,
     *     operating_income: float|null,
     *     net_income: float|null,
     *     net_revenue: float|null,
     *     assets: float|null
     * }
     */
    public function extractOperationalMetrics(array $engineResultPayload): array
    {
        $operatingIncome = $this->valueFrom($engineResultPayload, ['operating_income']);
        $netIncome = $this->valueFrom($engineResultPayload, ['net_income', 'cf_net_income', 'bs_curr_ni']);
        $netRevenue = $this->valueFrom($engineResultPayload, ['net_revenue', 'revenue']);
        $assets = $this->valueFrom($engineResultPayload, ['assets', 'total_assets'])
            ?? $this->sumAssetValues($engineResultPayload);

        return [
            'operating_margin' => $this->valueFrom($engineResultPayload, ['operating_margin', 'n5_cov_margin'])
                ?? $this->safeDivide($operatingIncome, $netRevenue),
            'net_margin' => $this->valueFrom($engineResultPayload, ['net_margin'])
                ?? $this->safeDivide($netIncome, $netRevenue),
            'revenue_growth' => $this->valueFrom($engineResultPayload, ['revenue_growth', 'net_revenue_growth']),
            'roa' => $this->valueFrom($engineResultPayload, ['roa', 'return_on_assets'])
                ?? $this->safeDivide($netIncome, $assets),
            'current_ratio' => $this->valueFrom($engineResultPayload, ['current_ratio'])
                ?? $this->safeDivide(
                    $this->sumValues($engineResultPayload, ['bs_cash', 'bs_ar', 'bs_inventory', 'bs_prepaid']),
                    $this->sumValues($engineResultPayload, ['bs_ap', 'bs_wages', 'bs_mkt', 'bs_warranty_res', 'bs_sl_accrual', 'bs_excise', 'bs_curr_ltd', 'bs_def_rev']),
                ),
            'cash' => $this->valueFrom($engineResultPayload, ['cash', 'bs_cash']),
            'operating_income' => $operatingIncome,
            'net_income' => $netIncome,
            'net_revenue' => $netRevenue,
            'assets' => $assets,
        ];
    }

    /**
     * @return array{operational_weight: float, capital_structure_weight: float}
     */
    public function getPostBidWeightsForCourse(Course $course): array
    {
        $course->loadMissing('scenario');
        $config = $this->scenarioConfigService->validateOrFail(
            $this->scenarioConfigService->fromScenario($course->scenario),
        );

        return [
            'operational_weight' => (float) $config['postbid_operational_weight'],
            'capital_structure_weight' => (float) $config['postbid_capital_structure_weight'],
        ];
    }

    /**
     * @return array{
     *     current_ratio: float|null,
     *     debt_to_equity: float|null,
     *     interest_coverage: float|null,
     *     operating_margin: float|null,
     *     cash: float|null,
     *     current_debt: float|null,
     *     long_term_debt: float|null,
     *     equity: float|null,
     *     operating_income: float|null,
     *     interest_expense: float|null,
     *     net_revenue: float|null
     * }
     */
    public function extractCapitalStructureMetrics(array $engineResultPayload): array
    {
        $cash = $this->valueFrom($engineResultPayload, ['cash', 'bs_cash']);
        $currentDebt = $this->valueFrom($engineResultPayload, ['current_debt', 'bs_curr_ltd']);
        $longTermDebt = $this->valueFrom($engineResultPayload, ['long_term_debt', 'bs_ltd']);
        $equity = $this->valueFrom($engineResultPayload, ['equity', 'total_equity']);
        $operatingIncome = $this->valueFrom($engineResultPayload, ['operating_income']);
        $interestExpense = $this->valueFrom($engineResultPayload, ['interest_expense', 'is_interest', 'cf_cash_interest']);
        $netRevenue = $this->valueFrom($engineResultPayload, ['net_revenue', 'revenue']);

        $equity ??= $this->sumValues($engineResultPayload, ['bs_common', 'bs_retained', 'bs_curr_ni']);

        return [
            'current_ratio' => $this->valueFrom($engineResultPayload, ['current_ratio'])
                ?? $this->safeDivide(
                    $this->sumValues($engineResultPayload, ['bs_cash', 'bs_ar', 'bs_inventory', 'bs_prepaid']),
                    $this->sumValues($engineResultPayload, ['bs_ap', 'bs_wages', 'bs_mkt', 'bs_warranty_res', 'bs_sl_accrual', 'bs_excise', 'bs_curr_ltd', 'bs_def_rev']),
                ),
            'debt_to_equity' => $this->valueFrom($engineResultPayload, ['debt_to_equity'])
                ?? $this->safeDivide(($currentDebt ?? 0.0) + ($longTermDebt ?? 0.0), $equity),
            'interest_coverage' => $this->valueFrom($engineResultPayload, ['interest_coverage', 'n5_cov_interest'])
                ?? $this->interestCoverageFrom($operatingIncome, $interestExpense),
            'operating_margin' => $this->valueFrom($engineResultPayload, ['operating_margin', 'n5_cov_margin'])
                ?? $this->safeDivide($operatingIncome, $netRevenue),
            'cash' => $cash,
            'current_debt' => $currentDebt,
            'long_term_debt' => $longTermDebt,
            'equity' => $equity,
            'operating_income' => $operatingIncome,
            'interest_expense' => $interestExpense,
            'net_revenue' => $netRevenue,
        ];
    }

    public function normalizeCurrentRatio(?float $currentRatio): float
    {
        return $this->clampScore(($currentRatio ?? 0.0) * 50.0);
    }

    public function normalizeDebtToEquity(?float $debtToEquity): float
    {
        return $this->clampScore(100.0 - (($debtToEquity ?? 0.0) * 50.0));
    }

    public function normalizeInterestCoverage(?float $interestCoverage): float
    {
        return $this->clampScore(($interestCoverage ?? 0.0) * 10.0);
    }

    public function normalizeOperatingMargin(?float $operatingMargin): float
    {
        return $this->clampScore(($operatingMargin ?? 0.0) * 500.0);
    }

    public function normalizeNetMargin(?float $netMargin): float
    {
        return $this->clampScore(($netMargin ?? 0.0) * 500.0);
    }

    public function normalizeRevenueGrowth(?float $revenueGrowth): float
    {
        return $this->clampScore(50.0 + (($revenueGrowth ?? 0.0) * 250.0));
    }

    public function normalizeRoa(?float $roa): float
    {
        return $this->clampScore(($roa ?? 0.0) * 500.0);
    }

    public function normalizeCashCoverage(?float $cash, ?float $minimumCashBuffer): float
    {
        $minimumCashBuffer = $minimumCashBuffer !== null && $minimumCashBuffer > 0
            ? $minimumCashBuffer
            : self::DEFAULT_MINIMUM_CASH_BUFFER;

        return $this->clampScore((($cash ?? 0.0) / $minimumCashBuffer) * 50.0);
    }

    private function assertScoringAvailable(Course $course, CourseQuarter $quarter, Firm $firm): void
    {
        $this->assertCfxPostBidQuarter($course, $quarter);

        if ($firm->course_id !== $course->id) {
            throw new InvalidArgumentException('CFX Post-Bid scoring firm must belong to the course.');
        }
    }

    private function assertCfxPostBidQuarter(Course $course, CourseQuarter $quarter): void
    {
        $course->loadMissing('scenario');

        if (! $this->scenarioConfigService->isCfx($this->scenarioConfigService->fromScenario($course->scenario))) {
            throw new InvalidArgumentException('CFX Post-Bid scoring is available only for CFX courses.');
        }

        if ($quarter->course_id !== $course->id) {
            throw new InvalidArgumentException('CFX Post-Bid scoring quarter must belong to the course.');
        }

        if (! $this->phaseService->isPostBidPhase($quarter->quarter_number, $this->scenarioConfigService->getPhaseConfigForScenario($course->scenario))) {
            throw new InvalidArgumentException('CFX Post-Bid scoring is available only for Post-Bid quarters.');
        }
    }

    private function engineResultForFirmQuarter(CourseQuarter $quarter, Firm $firm): ?EngineResult
    {
        return EngineResult::query()
            ->where('course_quarter_id', $quarter->id)
            ->where('firm_id', $firm->id)
            ->first();
    }

    /**
     * @return array<string, null>
     */
    private function emptyMetrics(): array
    {
        return [
            'current_ratio' => null,
            'debt_to_equity' => null,
            'interest_coverage' => null,
            'operating_margin' => null,
            'cash' => null,
            'current_debt' => null,
            'long_term_debt' => null,
            'equity' => null,
            'operating_income' => null,
            'interest_expense' => null,
            'net_revenue' => null,
        ];
    }

    /**
     * @return array<string, null>
     */
    private function emptyOperationalMetrics(): array
    {
        return [
            'operating_margin' => null,
            'net_margin' => null,
            'revenue_growth' => null,
            'roa' => null,
            'current_ratio' => null,
            'cash' => null,
            'operating_income' => null,
            'net_income' => null,
            'net_revenue' => null,
            'assets' => null,
        ];
    }

    private function interestCoverageFrom(?float $operatingIncome, ?float $interestExpense): float
    {
        if (($operatingIncome ?? 0.0) <= 0.0) {
            return 0.0;
        }

        if (($interestExpense ?? 0.0) <= 0.0) {
            return 10.0;
        }

        return $operatingIncome / $interestExpense;
    }

    private function valueFrom(array $payload, array $keys): ?float
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $payload) && is_numeric($payload[$key])) {
                return (float) $payload[$key];
            }
        }

        return null;
    }

    private function sumValues(array $payload, array $keys): ?float
    {
        $hasAny = false;
        $sum = 0.0;

        foreach ($keys as $key) {
            if (array_key_exists($key, $payload) && is_numeric($payload[$key])) {
                $hasAny = true;
                $sum += (float) $payload[$key];
            }
        }

        return $hasAny ? $sum : null;
    }

    private function sumAssetValues(array $payload): ?float
    {
        $assetSum = $this->sumValues($payload, ['bs_cash', 'bs_ar', 'bs_inventory', 'bs_prepaid', 'bs_ppe_gross', 'bs_rou', 'bs_tech_net']);

        if ($assetSum === null) {
            return null;
        }

        return $assetSum - (float) ($payload['bs_accum_depr'] ?? 0.0);
    }

    private function safeDivide(?float $numerator, ?float $denominator): ?float
    {
        if ($numerator === null || $denominator === null || abs($denominator) < PHP_FLOAT_EPSILON) {
            return null;
        }

        return $numerator / $denominator;
    }

    private function nullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function clampScore(float $score): float
    {
        return max(0.0, min(100.0, $score));
    }
}
