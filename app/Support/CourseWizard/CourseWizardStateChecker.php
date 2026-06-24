<?php

namespace App\Support\CourseWizard;

use App\Enums\CourseState;
use App\Models\Course;

class CourseWizardStateChecker
{
    public function canAccess(Course $course, CourseWizardStep $step): bool
    {
        if ($this->shouldExitWizard($course)) {
            return false;
        }

        return $step->position() <= $this->nextAvailableStep($course)->position();
    }

    public function nextAvailableStep(Course $course): CourseWizardStep
    {
        return match ($course->state) {
            CourseState::CREATED => CourseWizardStep::QUARTERS,
            CourseState::QUARTERS_CONFIGURED => CourseWizardStep::DECISIONS,
            CourseState::DECISIONS_CONFIGURED => CourseWizardStep::INDUSTRY,
            CourseState::DEMAND_GENERATED => CourseWizardStep::FACULTY,
            CourseState::FACULTY_ASSIGNED => CourseWizardStep::DEPLOY,
            default => CourseWizardStep::DEPLOY,
        };
    }

    public function shouldExitWizard(Course $course): bool
    {
        return in_array($course->state, [
            CourseState::DEPLOYED_TO_FACULTY,
            CourseState::FACULTY_STUDENTS_INVITED,
            CourseState::FACULTY_GROUPS_FORMED,
            CourseState::DEPLOYED_TO_STUDENTS,
            CourseState::ACTIVE,
            CourseState::COMPLETED,
        ], true);
    }
}
