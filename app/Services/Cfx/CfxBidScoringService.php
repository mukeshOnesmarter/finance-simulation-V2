<?php

namespace App\Services\Cfx;

use App\Models\AcquisitionBid;
use App\Models\BidScore;
use App\Models\Course;
use App\Models\IntrinsicValuation;
use App\Models\User;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class CfxBidScoringService
{
    private const REASONING_SECTIONS = [
        'weakness_signals',
        'hidden_value',
        'accounting_elections',
        'valuation_method',
    ];

    public function __construct(
        private readonly CfxScenarioConfigService $scenarioConfigService,
    ) {}

    public function computeProximityScore(float $bidAmount, float $groundTruth): float
    {
        if ($groundTruth <= 0 || $bidAmount <= 0) {
            return 0.0;
        }

        $score = 100.0 * exp(-2.0 * abs($bidAmount - $groundTruth) / $groundTruth);

        return max(0.0, min(100.0, $score));
    }

    public function scoreBidProximity(AcquisitionBid $bid): BidScore
    {
        $groundTruth = $this->getGroundTruthForBid($bid);
        $proximityScore = $groundTruth === null
            ? 0.0
            : $this->computeProximityScore((float) $bid->bid_amount, (float) ($groundTruth->adjusted_value ?? $groundTruth->baseline_value));

        return BidScore::query()->updateOrCreate(
            ['bid_id' => $bid->id],
            ['proximity_score' => round($proximityScore, 4)],
        );
    }

    /**
     * @return Collection<int, BidScore>
     */
    public function scoreAllBidProximitiesForCourse(Course $course): Collection
    {
        return AcquisitionBid::query()
            ->where('course_id', $course->id)
            ->orderBy('submitted_at')
            ->orderBy('created_at')
            ->get()
            ->map(fn (AcquisitionBid $bid): BidScore => $this->scoreBidProximity($bid));
    }

    public function computeAdversarialCompositeScore(float $proximityScore, float $reasoningQualityScore, array $config = []): float
    {
        $config = $this->scenarioConfigService->validateOrFail($config);

        return ((float) $config['adversarial_proximity_weight'] * $proximityScore)
            + ((float) $config['adversarial_reasoning_weight'] * $reasoningQualityScore);
    }

    public function scoreBidComposite(AcquisitionBid $bid): BidScore
    {
        $score = BidScore::query()->firstOrCreate(['bid_id' => $bid->id]);
        $weights = $this->getAdversarialWeightsForCourse($bid->course);
        $compositeScore = $this->computeAdversarialCompositeScore(
            (float) ($score->proximity_score ?? 0),
            (float) ($score->reasoning_quality_score ?? 0),
            [
                'adversarial_proximity_weight' => $weights['proximity_weight'],
                'adversarial_reasoning_weight' => $weights['reasoning_weight'],
            ],
        );

        $score->forceFill([
            'composite_score' => round($compositeScore, 4),
            'proximity_weight' => $weights['proximity_weight'],
            'reasoning_weight' => $weights['reasoning_weight'],
        ])->save();

        return $score->refresh();
    }

    /**
     * @return Collection<int, BidScore>
     */
    public function scoreAllBidCompositesForCourse(Course $course): Collection
    {
        return AcquisitionBid::query()
            ->where('course_id', $course->id)
            ->orderBy('submitted_at')
            ->orderBy('created_at')
            ->get()
            ->map(fn (AcquisitionBid $bid): BidScore => $this->scoreBidComposite($bid));
    }

    /**
     * @return Collection<int, BidScore>
     */
    public function scoreAllBidsForCourse(Course $course): Collection
    {
        $this->scoreAllBidProximitiesForCourse($course);

        return $this->scoreAllBidCompositesForCourse($course);
    }

    /**
     * @return array{proximity_weight: float, reasoning_weight: float}
     */
    public function getAdversarialWeightsForCourse(Course $course): array
    {
        $course->loadMissing('scenario');
        $config = $this->scenarioConfigService->validateOrFail(
            $this->scenarioConfigService->fromScenario($course->scenario),
        );

        return [
            'proximity_weight' => (float) $config['adversarial_proximity_weight'],
            'reasoning_weight' => (float) $config['adversarial_reasoning_weight'],
        ];
    }

    public function gradeBidReasoning(AcquisitionBid $bid, array $sectionGrades, ?User $actor = null): BidScore
    {
        $grades = $this->validateReasoningGrades($sectionGrades);

        return BidScore::query()->updateOrCreate(
            ['bid_id' => $bid->id],
            [
                'reasoning_grades_by_section' => $grades,
                'reasoning_quality_score' => round($this->computeReasoningQualityScore($grades), 4),
                'graded_at' => now(),
                'graded_by_user_id' => $actor?->id,
            ],
        );
    }

    public function computeReasoningQualityScore(array $sectionGrades): float
    {
        $grades = $this->validateReasoningGrades($sectionGrades);

        return array_sum($grades) / count($grades);
    }

    /**
     * @return array<int, string>
     */
    public function getRequiredReasoningSections(): array
    {
        return self::REASONING_SECTIONS;
    }

    /**
     * @return array<string, float>
     */
    public function validateReasoningGrades(array $sectionGrades): array
    {
        $unknownSections = array_values(array_diff(array_keys($sectionGrades), self::REASONING_SECTIONS));

        if ($unknownSections !== []) {
            throw new InvalidArgumentException('Unknown reasoning grade section: '.$unknownSections[0].'.');
        }

        $normalized = [];

        foreach (self::REASONING_SECTIONS as $section) {
            if (! array_key_exists($section, $sectionGrades)) {
                throw new InvalidArgumentException("Reasoning grade section {$section} is required.");
            }

            if (! is_numeric($sectionGrades[$section])) {
                throw new InvalidArgumentException("Reasoning grade section {$section} must be numeric.");
            }

            $grade = (float) $sectionGrades[$section];

            if ($grade < 0) {
                throw new InvalidArgumentException("Reasoning grade section {$section} must be at least 0.");
            }

            if ($grade > 100) {
                throw new InvalidArgumentException("Reasoning grade section {$section} must be at most 100.");
            }

            $normalized[$section] = $grade;
        }

        return $normalized;
    }

    public function getGroundTruthForBid(AcquisitionBid $bid): ?IntrinsicValuation
    {
        if ($bid->target_firm_id === null) {
            return null;
        }

        return IntrinsicValuation::query()
            ->where('course_id', $bid->course_id)
            ->where('target_firm_id', $bid->target_firm_id)
            ->first();
    }
}
