<?php

namespace App\Services\Cfx;

use App\Models\Course;
use App\Models\CfxOverallScore;
use App\Models\User;
use DomainException;

class CfxFinalResultsPublicationService
{
    private const STATE_KEY = 'cfx_state';
    private const PUBLISHED_KEY = 'final_results_published';
    private const PUBLISHED_AT_KEY = 'final_results_published_at';
    private const PUBLISHED_BY_KEY = 'final_results_published_by_user_id';
    private const UNPUBLISHED_AT_KEY = 'final_results_unpublished_at';
    private const UNPUBLISHED_BY_KEY = 'final_results_unpublished_by_user_id';

    public function __construct(
        private readonly CfxScenarioConfigService $scenarioConfigService,
    ) {}

    public function isPublished(Course $course): bool
    {
        return ($this->stateForCourse($course)[self::PUBLISHED_KEY] ?? false) === true;
    }

    public function publish(Course $course, ?User $actor = null): Course
    {
        $this->assertCanPublish($course);

        $industryConfig = $this->industryConfigForCourse($course);
        $industryConfig[self::STATE_KEY] = array_merge($this->stateForCourse($course), [
            self::PUBLISHED_KEY => true,
            self::PUBLISHED_AT_KEY => now()->toISOString(),
            self::PUBLISHED_BY_KEY => $actor?->id,
        ]);

        $course->forceFill(['industry_config' => $industryConfig])->save();

        return $course->refresh();
    }

    public function unpublish(Course $course, ?User $actor = null): Course
    {
        $this->assertCfxCourse($course);

        $industryConfig = $this->industryConfigForCourse($course);
        $industryConfig[self::STATE_KEY] = array_merge($this->stateForCourse($course), [
            self::PUBLISHED_KEY => false,
            self::UNPUBLISHED_AT_KEY => now()->toISOString(),
            self::UNPUBLISHED_BY_KEY => $actor?->id,
        ]);

        $course->forceFill(['industry_config' => $industryConfig])->save();

        return $course->refresh();
    }

    public function assertCanPublish(Course $course): void
    {
        $this->assertCfxCourse($course);

        if (! CfxOverallScore::query()->where('course_id', $course->id)->exists()) {
            throw new DomainException('Overall CFX scores must be calculated before final results can be published.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function stateForCourse(Course $course): array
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

    private function assertCfxCourse(Course $course): void
    {
        $course->loadMissing('scenario');

        if (! $this->scenarioConfigService->isCfx($this->scenarioConfigService->fromScenario($course->scenario))) {
            throw new DomainException('Final CFX results publication is available only for CFX courses.');
        }
    }
}
