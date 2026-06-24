<?php

namespace App\Services\Cfx;

use App\Models\AcquisitionBid;
use App\Models\Course;
use App\Models\CfxOverallScore;
use App\Models\CfxPostBidScore;
use App\Models\EngineResult;
use App\Models\Firm;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class CfxOverallScoringService
{
    public function __construct(
        private readonly CfxScenarioConfigService $scenarioConfigService,
        private readonly CfxPhaseService $phaseService,
    ) {}

    public function computeOverallScore(float $buildScore, float $adversarialScore, float $postBidScore, array $config = []): float
    {
        $config = $this->scenarioConfigService->validateOrFail($config);

        return ((float) $config['overall_build_weight'] * $buildScore)
            + ((float) $config['overall_adversarial_weight'] * $adversarialScore)
            + ((float) $config['overall_postbid_weight'] * $postBidScore);
    }

    public function scoreFirm(Course $course, Firm $firm): CfxOverallScore
    {
        $this->assertCfxCourseFirm($course, $firm);

        $weights = $this->getOverallWeightsForCourse($course);
        $build = $this->buildPhaseScoreDetail($course, $firm);
        $adversarial = $this->adversarialPhaseScoreDetail($course, $firm);
        $postBid = $this->postBidPhaseScoreDetail($course, $firm);
        $overallScore = $this->computeOverallScore(
            $build['score'],
            $adversarial['score'],
            $postBid['score'],
            [
                'overall_build_weight' => $weights['build_weight'],
                'overall_adversarial_weight' => $weights['adversarial_weight'],
                'overall_postbid_weight' => $weights['post_bid_weight'],
            ],
        );

        return CfxOverallScore::query()->updateOrCreate(
            [
                'course_id' => $course->id,
                'firm_id' => $firm->id,
            ],
            [
                'build_score' => round($build['score'], 4),
                'adversarial_score' => round($adversarial['score'], 4),
                'post_bid_score' => round($postBid['score'], 4),
                'overall_score' => round($overallScore, 4),
                'build_weight' => round($weights['build_weight'], 4),
                'adversarial_weight' => round($weights['adversarial_weight'], 4),
                'post_bid_weight' => round($weights['post_bid_weight'], 4),
                'score_inputs' => [
                    'component_scores' => [
                        'build_score' => round($build['score'], 4),
                        'adversarial_score' => round($adversarial['score'], 4),
                        'post_bid_score' => round($postBid['score'], 4),
                    ],
                    'weights' => $weights,
                    'build' => $build,
                    'adversarial' => $adversarial,
                    'post_bid' => $postBid,
                    'missing_build_score' => $build['missing_score'],
                    'missing_adversarial_score' => $adversarial['missing_score'],
                    'missing_post_bid_score' => $postBid['missing_score'],
                ],
                'computed_at' => now(),
            ],
        )->refresh();
    }

    /**
     * @return Collection<int, CfxOverallScore>
     */
    public function scoreAllFirmsForCourse(Course $course): Collection
    {
        $this->assertCfxCourse($course);

        return Firm::query()
            ->where('course_id', $course->id)
            ->orderBy('firm_number')
            ->get()
            ->map(fn (Firm $firm): CfxOverallScore => $this->scoreFirm($course, $firm));
    }

    /**
     * @return array{build_weight: float, adversarial_weight: float, post_bid_weight: float}
     */
    public function getOverallWeightsForCourse(Course $course): array
    {
        $course->loadMissing('scenario');
        $config = $this->scenarioConfigService->validateOrFail(
            $this->scenarioConfigService->fromScenario($course->scenario),
        );

        return [
            'build_weight' => (float) $config['overall_build_weight'],
            'adversarial_weight' => (float) $config['overall_adversarial_weight'],
            'post_bid_weight' => (float) $config['overall_postbid_weight'],
        ];
    }

    public function computeBuildPhaseScore(Course $course, Firm $firm): float
    {
        $this->assertCfxCourseFirm($course, $firm);

        return $this->buildPhaseScoreDetail($course, $firm)['score'];
    }

    public function computeAdversarialPhaseScore(Course $course, Firm $firm): float
    {
        $this->assertCfxCourseFirm($course, $firm);

        return $this->adversarialPhaseScoreDetail($course, $firm)['score'];
    }

    public function computePostBidPhaseScore(Course $course, Firm $firm): float
    {
        $this->assertCfxCourseFirm($course, $firm);

        return $this->postBidPhaseScoreDetail($course, $firm)['score'];
    }

    /**
     * @return array{
     *     score: float,
     *     source_engine_result_ids: array<int, string>,
     *     source_scores: array<int, float>,
     *     missing_score: bool
     * }
     */
    private function buildPhaseScoreDetail(Course $course, Firm $firm): array
    {
        $phaseConfig = $this->scenarioConfigService->getPhaseConfigForScenario($course->scenario);

        $results = EngineResult::query()
            ->where('firm_id', $firm->id)
            ->whereHas('courseQuarter', function ($query) use ($course): void {
                $query->where('course_id', $course->id);
            })
            ->with('courseQuarter')
            ->get()
            ->filter(fn (EngineResult $result): bool => $this->phaseService->isBuildPhase($result->courseQuarter->quarter_number, $phaseConfig))
            ->sortBy(fn (EngineResult $result): int => $result->courseQuarter->quarter_number)
            ->values();

        $scores = $results
            ->map(fn (EngineResult $result): ?float => $this->scoreFromEnginePayload($result->results ?? []))
            ->filter(fn (?float $score): bool => $score !== null)
            ->values();

        return [
            'score' => $scores->isEmpty() ? 0.0 : (float) $scores->avg(),
            'source_engine_result_ids' => $results->pluck('id')->values()->all(),
            'source_scores' => $scores->all(),
            'missing_score' => $scores->isEmpty(),
        ];
    }

    /**
     * @return array{score: float, bid_id: string|null, bid_score_id: string|null, missing_score: bool}
     */
    private function adversarialPhaseScoreDetail(Course $course, Firm $firm): array
    {
        $bid = AcquisitionBid::query()
            ->where('course_id', $course->id)
            ->where('bidding_firm_id', $firm->id)
            ->with('score')
            ->first();

        $score = $bid?->score?->composite_score;

        return [
            'score' => $score === null ? 0.0 : (float) $score,
            'bid_id' => $bid?->id,
            'bid_score_id' => $bid?->score?->id,
            'missing_score' => $score === null,
        ];
    }

    /**
     * @return array{
     *     score: float,
     *     source_post_bid_score_ids: array<int, string>,
     *     source_scores: array<int, float>,
     *     missing_score: bool
     * }
     */
    private function postBidPhaseScoreDetail(Course $course, Firm $firm): array
    {
        $phaseConfig = $this->scenarioConfigService->getPhaseConfigForScenario($course->scenario);

        $scores = CfxPostBidScore::query()
            ->where('course_id', $course->id)
            ->where('firm_id', $firm->id)
            ->whereNotNull('composite_score')
            ->with('courseQuarter')
            ->orderBy('course_quarter_id')
            ->get()
            ->filter(fn (CfxPostBidScore $score): bool => $score->courseQuarter !== null
                && $this->phaseService->isPostBidPhase($score->courseQuarter->quarter_number, $phaseConfig))
            ->values();

        $scoreValues = $scores
            ->pluck('composite_score')
            ->map(fn (mixed $score): float => (float) $score)
            ->values();

        return [
            'score' => $scoreValues->isEmpty() ? 0.0 : (float) $scoreValues->avg(),
            'source_post_bid_score_ids' => $scores->pluck('id')->values()->all(),
            'source_scores' => $scoreValues->all(),
            'missing_score' => $scoreValues->isEmpty(),
        ];
    }

    private function scoreFromEnginePayload(array $payload): ?float
    {
        $directScore = $this->valueFrom($payload, ['total_score', 'overall_score', 'composite_score', 'firm_score']);

        if ($directScore !== null) {
            return $this->clampScore($directScore);
        }

        $derivedScores = collect([
            $this->normalizeMargin($this->valueFrom($payload, ['operating_margin', 'n5_cov_margin'])),
            $this->normalizeMargin($this->valueFrom($payload, ['net_margin'])),
            $this->normalizeRevenueGrowth($this->valueFrom($payload, ['revenue_growth', 'net_revenue_growth'])),
            $this->normalizeMargin($this->valueFrom($payload, ['roa', 'return_on_assets'])),
        ])->filter(fn (?float $score): bool => $score !== null);

        return $derivedScores->isEmpty() ? null : (float) $derivedScores->avg();
    }

    private function normalizeMargin(?float $value): ?float
    {
        return $value === null ? null : $this->clampScore($value * 500.0);
    }

    private function normalizeRevenueGrowth(?float $value): ?float
    {
        return $value === null ? null : $this->clampScore(50.0 + ($value * 250.0));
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

    private function clampScore(float $score): float
    {
        return max(0.0, min(100.0, $score));
    }

    private function assertCfxCourseFirm(Course $course, Firm $firm): void
    {
        $this->assertCfxCourse($course);

        if ($firm->course_id !== $course->id) {
            throw new InvalidArgumentException('CFX overall scoring firm must belong to the course.');
        }
    }

    private function assertCfxCourse(Course $course): void
    {
        $course->loadMissing('scenario');

        if (! $this->scenarioConfigService->isCfx($this->scenarioConfigService->fromScenario($course->scenario))) {
            throw new InvalidArgumentException('CFX overall scoring is available only for CFX courses.');
        }
    }
}
