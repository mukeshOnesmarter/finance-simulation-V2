<?php

namespace App\Support\CourseWizard;

use App\Models\Course;

class CourseWizardNavigator
{
    public function __construct(
        private CourseWizardStateChecker $stateChecker,
    ) {}

    public function routeFor(CourseWizardStep $step, ?Course $course = null): string
    {
        $parameters = $step->requiresCourse() && $course !== null ? ['course' => $course] : [];

        return route($step->routeName(), $parameters);
    }

    public function fallbackRoute(): string
    {
        return route('admin.courses.index');
    }

    /**
     * @return array<int, array{step: CourseWizardStep, label: string, url: string|null, position: int, active: bool, available: bool}>
     */
    public function progressItems(CourseWizardStep $currentStep, ?Course $course = null): array
    {
        return array_map(function (CourseWizardStep $step) use ($currentStep, $course): array {
            $available = ! $step->requiresCourse()
                || ($course !== null && $this->stateChecker->canAccess($course, $step));

            return [
                'step' => $step,
                'label' => $step->label(),
                'url' => $available ? $this->routeFor($step, $course) : null,
                'position' => $step->position(),
                'active' => $step === $currentStep,
                'available' => $available,
            ];
        }, CourseWizardStep::ordered());
    }
}
