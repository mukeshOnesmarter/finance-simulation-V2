<?php

namespace App\Services\Cfx;

use App\Enums\CourseQuarterState;
use App\Enums\FirmState;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\User;
use Illuminate\Support\Carbon;

class CfxTransitionService
{
    private const STATE_KEY = 'cfx_state';
    private const BUILD_DISCLOSURE_OCCURRED_KEY = 'build_disclosure_occurred';
    private const BUILD_DISCLOSURE_AT_KEY = 'build_disclosure_at';
    private const BUILD_DISCLOSURE_TRIGGERED_BY_USER_ID_KEY = 'build_disclosure_triggered_by_user_id';

    public function __construct(
        private readonly CfxPhaseService $phaseService,
        private readonly CfxScenarioConfigService $scenarioConfigService,
    ) {}

    public function hasBuildDisclosureOccurred(Course $course): bool
    {
        return ($this->stateForCourse($course)[self::BUILD_DISCLOSURE_OCCURRED_KEY] ?? false) === true;
    }

    public function getBuildDisclosureTimestamp(Course $course): ?Carbon
    {
        $timestamp = $this->stateForCourse($course)[self::BUILD_DISCLOSURE_AT_KEY] ?? null;

        return is_string($timestamp) ? Carbon::parse($timestamp) : null;
    }

    public function triggerBuildDisclosure(Course $course, ?User $actor = null): bool
    {
        if ($this->hasBuildDisclosureOccurred($course)) {
            return false;
        }

        $industryConfig = $this->industryConfigForCourse($course);
        $industryConfig[self::STATE_KEY] = array_merge($this->stateForCourse($course), [
            self::BUILD_DISCLOSURE_OCCURRED_KEY => true,
            self::BUILD_DISCLOSURE_AT_KEY => now()->toISOString(),
            self::BUILD_DISCLOSURE_TRIGGERED_BY_USER_ID_KEY => $actor?->id,
        ]);

        $course->forceFill(['industry_config' => $industryConfig])->save();

        if ($this->isCfxCourse($course->refresh())) {
            app(CfxDcfValuationService::class)->computeAllBaselinesForCourse($course->refresh());
        }

        return true;
    }

    public function isInAdversarialDisclosureState(Course $course): bool
    {
        return $this->hasBuildDisclosureOccurred($course);
    }

    public function shouldTriggerBuildDisclosure(Course $course, CourseQuarter $quarter): bool
    {
        if (! $this->isCfxCourse($course)) {
            return false;
        }

        if ($quarter->course_id !== $course->id) {
            return false;
        }

        if (! $this->phaseService->isFinalBuildQuarter($quarter->quarter_number, $this->phaseConfigForCourse($course))) {
            return false;
        }

        if (! in_array($quarter->state, [
            CourseQuarterState::CLOSED,
            CourseQuarterState::CLOSED_DECISIONS,
            CourseQuarterState::CLOSED_PROCESSING,
            CourseQuarterState::CLOSED_RELEASED,
        ], true)) {
            return false;
        }

        return $this->allActiveFirmsHaveClosedBuildQuarter($course, $quarter);
    }

    public function allActiveFirmsHaveClosedBuildQuarter(Course $course, CourseQuarter $quarter): bool
    {
        if ($quarter->course_id !== $course->id) {
            return false;
        }

        $activeFirmIds = Firm::query()
            ->where('course_id', $course->id)
            ->where('state', FirmState::ACTIVE->value)
            ->pluck('id');

        if ($activeFirmIds->isEmpty()) {
            return false;
        }

        $readyFirmCount = FirmQuarterDecision::query()
            ->where('course_quarter_id', $quarter->id)
            ->whereIn('firm_id', $activeFirmIds)
            ->where(function ($query): void {
                $query->whereNotNull('submitted_at')
                    ->orWhereNotNull('locked_at');
            })
            ->distinct('firm_id')
            ->count('firm_id');

        return $readyFirmCount === $activeFirmIds->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function stateForCourse(Course $course): array
    {
        $state = $this->industryConfigForCourse($course)[self::STATE_KEY] ?? [];

        return is_array($state) ? $state : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function industryConfigForCourse(Course $course): array
    {
        return is_array($course->industry_config) ? $course->industry_config : [];
    }

    private function isCfxCourse(Course $course): bool
    {
        $course->loadMissing('scenario');

        return $this->scenarioConfigService->isCfx(
            $this->scenarioConfigService->fromScenario($course->scenario),
        );
    }

    /**
     * @return array{build_phase_quarters: int, adversarial_phase_quarters: int, post_bid_phase_quarters: int}
     */
    private function phaseConfigForCourse(Course $course): array
    {
        $course->loadMissing('scenario');

        return $this->scenarioConfigService->getPhaseConfigForScenario($course->scenario);
    }
}
