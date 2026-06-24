<?php

namespace App\Services\Cfx;

use App\Models\AcquisitionBid;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CfxFinancingImpact;
use App\Models\User;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class CfxFinancingImpactService
{
    private const FINANCING_DEBT = 'debt';
    private const FINANCING_EQUITY = 'equity';
    private const FINANCING_CASH = 'cash';

    private const DEFAULT_MINIMUM_CASH_BUFFER = 1000000.0;
    private const DEFAULT_BORROWING_LIMIT = 50000000.0;
    private const CURRENT_DEBT_SPLIT = 0.10;
    private const LONG_TERM_DEBT_SPLIT = 0.90;

    public function __construct(
        private readonly CfxScenarioConfigService $scenarioConfigService,
        private readonly CfxPhaseService $phaseService,
        private readonly CfxTransitionService $transitionService,
    ) {}

    public function applyFinancingImpact(
        AcquisitionBid $bid,
        CourseQuarter $postBidQuarter,
        array $openingBalanceSheet,
        ?User $actor = null,
    ): CfxFinancingImpact {
        $course = $bid->course()->with('scenario')->firstOrFail();
        $this->assertCfxCourse($course);
        $this->assertPostBidStart($course, $postBidQuarter);

        if ($postBidQuarter->course_id !== $course->id) {
            throw new InvalidArgumentException('Post-Bid quarter must belong to the bid course.');
        }

        if ($bid->bidding_firm_id === null) {
            throw new InvalidArgumentException('Acquisition bid must have a bidding firm.');
        }

        $bidAmount = max(0.0, (float) ($bid->bid_amount ?? 0));
        $method = $bid->financing_method === null ? null : strtolower((string) $bid->financing_method);
        $before = $this->normalizeBalanceSheet($openingBalanceSheet);

        $impact = match ($method) {
            self::FINANCING_DEBT => $this->computeDebtFinancingImpact($bidAmount, $openingBalanceSheet),
            self::FINANCING_EQUITY => $this->computeEquityFinancingImpact($bidAmount, $openingBalanceSheet),
            self::FINANCING_CASH => $this->computeCashFinancingImpact($bidAmount, $openingBalanceSheet),
            null, '' => $this->zeroImpact($openingBalanceSheet),
            default => throw new InvalidArgumentException("Unsupported CFX financing method: {$method}."),
        };

        return CfxFinancingImpact::query()->updateOrCreate(
            [
                'course_id' => $course->id,
                'course_quarter_id' => $postBidQuarter->id,
                'acquisition_bid_id' => $bid->id,
                'firm_id' => $bid->bidding_firm_id,
            ],
            [
                'financing_method' => $method,
                'bid_amount' => round($bidAmount, 2),
                'cash_before' => round($before['cash'], 2),
                'cash_after' => round($impact['cash_after'], 2),
                'current_debt_before' => round($before['current_debt'], 2),
                'current_debt_after' => round($impact['current_debt_after'], 2),
                'long_term_debt_before' => round($before['long_term_debt'], 2),
                'long_term_debt_after' => round($impact['long_term_debt_after'], 2),
                'common_equity_before' => round($before['common_equity'], 2),
                'common_equity_after' => round($impact['common_equity_after'], 2),
                'auto_draw_amount' => round($impact['auto_draw_amount'], 2),
                'distress_mode' => (bool) $impact['distress_mode'],
                'applied_at' => now(),
                'applied_by_user_id' => $actor?->id,
            ],
        );
    }

    /**
     * @return Collection<int, CfxFinancingImpact>
     */
    public function applyAllForCourse(Course $course, CourseQuarter $postBidQuarter, ?User $actor = null): Collection
    {
        $this->assertCfxCourse($course);
        $this->assertPostBidStart($course, $postBidQuarter);

        return AcquisitionBid::query()
            ->where('course_id', $course->id)
            ->whereNotNull('locked_at')
            ->orderBy('submitted_at')
            ->orderBy('created_at')
            ->get()
            ->map(fn (AcquisitionBid $bid): CfxFinancingImpact => $this->applyFinancingImpact($bid, $postBidQuarter, [], $actor));
    }

    public function shouldApplyOnQuarterTransition(Course $course, CourseQuarter $quarter): bool
    {
        $course->loadMissing('scenario');

        if (! $this->scenarioConfigService->isCfx($this->scenarioConfigService->fromScenario($course->scenario))) {
            return false;
        }

        if (! $this->transitionService->hasBuildDisclosureOccurred($course)) {
            return false;
        }

        if ($quarter->course_id !== $course->id) {
            return false;
        }

        $phaseConfig = $this->scenarioConfigService->getPhaseConfigForScenario($course->scenario);
        $firstPostBidQuarter = $phaseConfig['build_phase_quarters'] + $phaseConfig['adversarial_phase_quarters'] + 1;

        if ($quarter->quarter_number !== $firstPostBidQuarter) {
            return false;
        }

        if (! $this->phaseService->isPostBidPhase($quarter->quarter_number, $phaseConfig)) {
            return false;
        }

        if ($this->hasAppliedImpactsForQuarter($course, $quarter)) {
            return false;
        }

        return $this->courseHasOnlyLockedBids($course);
    }

    /**
     * @return array<string, float|bool>
     */
    public function computeDebtFinancingImpact(float $bidAmount, array $openingBalanceSheet): array
    {
        $before = $this->normalizeBalanceSheet($openingBalanceSheet);

        return $this->impactPayload(
            cashAfter: $before['cash'],
            currentDebtAfter: $before['current_debt'] + ($bidAmount * self::CURRENT_DEBT_SPLIT),
            longTermDebtAfter: $before['long_term_debt'] + ($bidAmount * self::LONG_TERM_DEBT_SPLIT),
            commonEquityAfter: $before['common_equity'],
        );
    }

    /**
     * @return array<string, float|bool>
     */
    public function computeEquityFinancingImpact(float $bidAmount, array $openingBalanceSheet): array
    {
        $before = $this->normalizeBalanceSheet($openingBalanceSheet);

        return $this->impactPayload(
            cashAfter: $before['cash'],
            currentDebtAfter: $before['current_debt'],
            longTermDebtAfter: $before['long_term_debt'],
            commonEquityAfter: $before['common_equity'] + $bidAmount,
        );
    }

    /**
     * @return array<string, float|bool>
     */
    public function computeCashFinancingImpact(float $bidAmount, array $openingBalanceSheet, array $config = []): array
    {
        $before = $this->normalizeBalanceSheet($openingBalanceSheet);
        $minimumCashBuffer = (float) ($config['minimum_cash_buffer'] ?? self::DEFAULT_MINIMUM_CASH_BUFFER);
        $borrowingLimit = (float) ($config['borrowing_limit'] ?? $openingBalanceSheet['borrowing_limit'] ?? self::DEFAULT_BORROWING_LIMIT);
        $cashAfterBid = $before['cash'] - $bidAmount;
        $shortfall = max(0.0, $minimumCashBuffer - $cashAfterBid);
        $existingDebt = $before['current_debt'] + $before['long_term_debt'];
        $availableBorrowing = max(0.0, $borrowingLimit - $existingDebt);
        $autoDraw = min($shortfall, $availableBorrowing);

        return $this->impactPayload(
            cashAfter: $cashAfterBid + $autoDraw,
            currentDebtAfter: $before['current_debt'] + ($autoDraw * self::CURRENT_DEBT_SPLIT),
            longTermDebtAfter: $before['long_term_debt'] + ($autoDraw * self::LONG_TERM_DEBT_SPLIT),
            commonEquityAfter: $before['common_equity'],
            autoDrawAmount: $autoDraw,
            distressMode: $shortfall > $availableBorrowing,
        );
    }

    public function assertPostBidStart(Course $course, CourseQuarter $quarter): void
    {
        if ($quarter->course_id !== $course->id) {
            throw new InvalidArgumentException('Post-Bid quarter must belong to the course.');
        }

        $phaseConfig = $this->scenarioConfigService->getPhaseConfigForScenario($course->loadMissing('scenario')->scenario);
        $firstPostBidQuarter = $phaseConfig['build_phase_quarters'] + $phaseConfig['adversarial_phase_quarters'] + 1;

        if (! $this->phaseService->isPostBidPhase($quarter->quarter_number, $phaseConfig) || $quarter->quarter_number !== $firstPostBidQuarter) {
            throw new InvalidArgumentException('Financing impact can only be applied to the first Post-Bid quarter.');
        }
    }

    private function assertCfxCourse(Course $course): void
    {
        if (! $this->scenarioConfigService->isCfx($this->scenarioConfigService->fromScenario($course->loadMissing('scenario')->scenario))) {
            throw new InvalidArgumentException('CFX financing impact is available only for CFX courses.');
        }
    }

    private function hasAppliedImpactsForQuarter(Course $course, CourseQuarter $quarter): bool
    {
        return CfxFinancingImpact::query()
            ->where('course_id', $course->id)
            ->where('course_quarter_id', $quarter->id)
            ->exists();
    }

    private function courseHasOnlyLockedBids(Course $course): bool
    {
        $bids = AcquisitionBid::query()
            ->where('course_id', $course->id)
            ->get(['id', 'locked_at']);

        return $bids->isNotEmpty()
            && $bids->every(fn (AcquisitionBid $bid): bool => $bid->locked_at !== null);
    }

    /**
     * @return array{cash: float, current_debt: float, long_term_debt: float, common_equity: float}
     */
    private function normalizeBalanceSheet(array $openingBalanceSheet): array
    {
        return [
            'cash' => (float) ($openingBalanceSheet['cash'] ?? 0),
            'current_debt' => (float) ($openingBalanceSheet['current_debt'] ?? 0),
            'long_term_debt' => (float) ($openingBalanceSheet['long_term_debt'] ?? 0),
            'common_equity' => (float) ($openingBalanceSheet['common_equity'] ?? 0),
        ];
    }

    /**
     * @return array<string, float|bool>
     */
    private function zeroImpact(array $openingBalanceSheet): array
    {
        $before = $this->normalizeBalanceSheet($openingBalanceSheet);

        return $this->impactPayload(
            cashAfter: $before['cash'],
            currentDebtAfter: $before['current_debt'],
            longTermDebtAfter: $before['long_term_debt'],
            commonEquityAfter: $before['common_equity'],
        );
    }

    /**
     * @return array<string, float|bool>
     */
    private function impactPayload(
        float $cashAfter,
        float $currentDebtAfter,
        float $longTermDebtAfter,
        float $commonEquityAfter,
        float $autoDrawAmount = 0.0,
        bool $distressMode = false,
    ): array {
        return [
            'cash_after' => $cashAfter,
            'current_debt_after' => $currentDebtAfter,
            'long_term_debt_after' => $longTermDebtAfter,
            'common_equity_after' => $commonEquityAfter,
            'auto_draw_amount' => $autoDrawAmount,
            'distress_mode' => $distressMode,
        ];
    }
}
