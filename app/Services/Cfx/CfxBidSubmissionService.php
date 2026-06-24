<?php

namespace App\Services\Cfx;

use App\Enums\CourseQuarterState;
use App\Models\AcquisitionBid;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Firm;
use App\Models\User;
use DomainException;
use InvalidArgumentException;

class CfxBidSubmissionService
{
    public const FINANCING_METHOD_DEBT = 'debt';
    public const FINANCING_METHOD_EQUITY = 'equity';
    public const FINANCING_METHOD_CASH = 'cash';

    public const SECTION_WEAKNESS_SIGNALS = 'weakness_signals';
    public const SECTION_HIDDEN_VALUE = 'hidden_value';
    public const SECTION_ACCOUNTING_ELECTIONS = 'accounting_elections';
    public const SECTION_VALUATION_METHOD_ASSUMPTIONS = 'valuation_method_assumptions';

    private const MAX_SECTION_LENGTH = 5000;

    public function __construct(
        private readonly CfxPhaseService $phaseService,
        private readonly CfxScenarioConfigService $scenarioConfigService,
        private readonly CfxTransitionService $transitionService,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public function submitBid(Course $course, Firm $biddingFirm, Firm $targetFirm, array $payload, ?User $actor = null): AcquisitionBid
    {
        $existingBid = $this->getBidForFirm($course, $biddingFirm);
        $this->assertUnlocked($existingBid);

        $this->assertSubmissionWindowOpen($course);
        $this->validateTarget($course, $biddingFirm, $targetFirm);

        $normalizedPayload = $this->normalizePayload($payload);

        return AcquisitionBid::query()->updateOrCreate(
            [
                'course_id' => $course->id,
                'bidding_firm_id' => $biddingFirm->id,
            ],
            [
                'target_firm_id' => $targetFirm->id,
                'bid_amount' => $normalizedPayload['bid_amount'],
                'financing_method' => $normalizedPayload['financing_method'],
                'reasoning_weakness_signals' => $normalizedPayload[self::SECTION_WEAKNESS_SIGNALS],
                'reasoning_hidden_value' => $normalizedPayload[self::SECTION_HIDDEN_VALUE],
                'reasoning_accounting_elections' => $normalizedPayload[self::SECTION_ACCOUNTING_ELECTIONS],
                'reasoning_valuation_method' => $normalizedPayload[self::SECTION_VALUATION_METHOD_ASSUMPTIONS],
                'submitted_at' => now(),
                'submitted_by_user_id' => $actor?->id,
            ],
        )->refresh();
    }

    public function getBidForFirm(Course $course, Firm $biddingFirm): ?AcquisitionBid
    {
        if ($biddingFirm->course_id !== $course->id) {
            return null;
        }

        return AcquisitionBid::query()
            ->where('course_id', $course->id)
            ->where('bidding_firm_id', $biddingFirm->id)
            ->first();
    }

    public function hasSubmittedBid(Course $course, Firm $biddingFirm): bool
    {
        return $this->getBidForFirm($course, $biddingFirm)?->submitted_at !== null;
    }

    public function lockBid(AcquisitionBid $bid, ?User $actor = null): AcquisitionBid
    {
        if ($bid->locked_at === null) {
            $bid->forceFill(['locked_at' => now()])->save();
        }

        return $bid->refresh();
    }

    public function lockAllBidsForCourse(Course $course, ?User $actor = null): int
    {
        $bids = AcquisitionBid::query()
            ->where('course_id', $course->id)
            ->whereNull('locked_at')
            ->get();

        $bids->each(fn (AcquisitionBid $bid) => $this->lockBid($bid, $actor));

        return $bids->count();
    }

    public function shouldLockBidsOnQuarterClose(Course $course, CourseQuarter $quarter): bool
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

        if (! $this->phaseService->isFinalAdversarialQuarter($quarter->quarter_number, $this->phaseConfigForCourse($course))) {
            return false;
        }

        return in_array($quarter->state, [
            CourseQuarterState::CLOSED,
            CourseQuarterState::CLOSED_DECISIONS,
            CourseQuarterState::CLOSED_PROCESSING,
            CourseQuarterState::CLOSED_RELEASED,
        ], true);
    }

    public function createNoBidRecord(Course $course, Firm $biddingFirm, ?User $actor = null): AcquisitionBid
    {
        if ($biddingFirm->course_id !== $course->id) {
            throw new DomainException('CFX bid submission requires the bidding firm to belong to the course.');
        }

        $existingBid = $this->getBidForFirm($course, $biddingFirm);
        $this->assertUnlocked($existingBid);

        $this->assertSubmissionWindowOpen($course);

        return AcquisitionBid::query()->updateOrCreate(
            [
                'course_id' => $course->id,
                'bidding_firm_id' => $biddingFirm->id,
            ],
            [
                'target_firm_id' => null,
                'bid_amount' => null,
                'financing_method' => null,
                'reasoning_weakness_signals' => null,
                'reasoning_hidden_value' => null,
                'reasoning_accounting_elections' => null,
                'reasoning_valuation_method' => null,
                'submitted_at' => now(),
                'submitted_by_user_id' => $actor?->id,
            ],
        )->refresh();
    }

    public function validateTarget(Course $course, Firm $biddingFirm, Firm $targetFirm): void
    {
        if ($biddingFirm->course_id !== $course->id) {
            throw new DomainException('CFX bid submission requires the bidding firm to belong to the course.');
        }

        if ($targetFirm->course_id !== $course->id) {
            throw new DomainException('CFX bid target must belong to the same course.');
        }

        if ($biddingFirm->id === $targetFirm->id) {
            throw new DomainException('CFX bid target must be a rival firm.');
        }
    }

    public function assertBidSubmissionAvailable(Course $course, CourseQuarter $quarter): void
    {
        $course->loadMissing('scenario');

        if (! $this->scenarioConfigService->isCfx($this->scenarioConfigService->fromScenario($course->scenario))) {
            throw new DomainException('CFX bid submission is available only for CFX courses.');
        }

        if (! $this->transitionService->hasBuildDisclosureOccurred($course)) {
            throw new DomainException('CFX bid submission is available only after Build Phase disclosure.');
        }

        if ($quarter->course_id !== $course->id) {
            throw new DomainException('CFX bid submission quarter must belong to the course.');
        }

        if (! $this->phaseService->isFinalAdversarialQuarter($quarter->quarter_number, $this->phaseConfigForCourse($course))) {
            throw new DomainException('CFX bid submission is available only in the final Adversarial Phase quarter.');
        }

        if ($quarter->state !== CourseQuarterState::OPEN) {
            throw new DomainException('CFX bid submission requires the final Adversarial Phase quarter to be open.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function reasoningSections(): array
    {
        return [
            self::SECTION_WEAKNESS_SIGNALS => 'Weakness Signals',
            self::SECTION_HIDDEN_VALUE => 'Hidden Value',
            self::SECTION_ACCOUNTING_ELECTIONS => 'Accounting Elections',
            self::SECTION_VALUATION_METHOD_ASSUMPTIONS => 'Valuation Method and Assumptions',
        ];
    }

    /**
     * @return array<int, string>
     */
    public function financingMethods(): array
    {
        return [
            self::FINANCING_METHOD_DEBT,
            self::FINANCING_METHOD_EQUITY,
            self::FINANCING_METHOD_CASH,
        ];
    }

    private function assertSubmissionWindowOpen(Course $course): void
    {
        $quarter = $this->currentSubmissionQuarter($course);

        if ($quarter === null) {
            throw new DomainException('CFX bid submission is available only during the open final Adversarial Phase quarter.');
        }

        $this->assertBidSubmissionAvailable($course, $quarter);
    }

    private function currentSubmissionQuarter(Course $course): ?CourseQuarter
    {
        $course->loadMissing('scenario');
        $phaseConfig = $this->phaseConfigForCourse($course);

        return $course->quarters()
            ->where('quarter_number', $phaseConfig['build_phase_quarters'] + $phaseConfig['adversarial_phase_quarters'])
            ->first();
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, float|string>
     */
    private function normalizePayload(array $payload): array
    {
        $allowedKeys = array_merge(['bid_amount', 'financing_method'], array_keys($this->reasoningSections()));
        $unknownKeys = array_diff(array_keys($payload), $allowedKeys);

        if ($unknownKeys !== []) {
            throw new InvalidArgumentException('Unknown CFX bid payload key: '.array_values($unknownKeys)[0].'.');
        }

        $bidAmount = $payload['bid_amount'] ?? null;

        if (! is_numeric($bidAmount) || (float) $bidAmount <= 0.0) {
            throw new InvalidArgumentException('Bid amount must be numeric and greater than zero.');
        }

        $financingMethod = $payload['financing_method'] ?? null;

        if (! is_string($financingMethod) || ! in_array(strtolower($financingMethod), $this->financingMethods(), true)) {
            throw new InvalidArgumentException('Financing method must be debt, equity, or cash.');
        }

        $normalized = [
            'bid_amount' => round((float) $bidAmount, 2),
            'financing_method' => strtolower($financingMethod),
        ];

        foreach ($this->reasoningSections() as $key => $label) {
            if (! array_key_exists($key, $payload)) {
                throw new InvalidArgumentException("{$label} is required.");
            }

            $value = $payload[$key];

            if (! is_string($value)) {
                throw new InvalidArgumentException("{$label} must be text.");
            }

            $value = trim($value);

            if ($value === '') {
                throw new InvalidArgumentException("{$label} is required.");
            }

            if (strlen($value) > self::MAX_SECTION_LENGTH) {
                throw new InvalidArgumentException("{$label} must be ".self::MAX_SECTION_LENGTH.' characters or fewer.');
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

    private function assertUnlocked(?AcquisitionBid $bid): void
    {
        if ($bid?->locked_at !== null) {
            throw new DomainException('CFX bid cannot be changed after it is locked.');
        }
    }

    /**
     * @return array{build_phase_quarters: int, adversarial_phase_quarters: int, post_bid_phase_quarters: int}
     */
    private function phaseConfigForCourse(Course $course): array
    {
        $course->loadMissing('scenario');

        return $this->scenarioConfigService->getPhaseConfigForScenario($course->scenario);
    }

    public function getBidForTarget(
        Course $course,
        Firm $biddingFirm,
        Firm $targetFirm
    ): ?AcquisitionBid {
        if ($biddingFirm->course_id !== $course->id) {
            return null;
        }

        return AcquisitionBid::query()
            ->where('course_id', $course->id)
            ->where('bidding_firm_id', $biddingFirm->id)
            ->where('target_firm_id', $targetFirm->id)
            ->first();
    }
}
