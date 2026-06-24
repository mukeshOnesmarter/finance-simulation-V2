<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CourseState;
use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class CourseResumeController extends Controller
{
    public function __invoke(Course $course): RedirectResponse
    {
        Gate::authorize('manage', $course);

        return redirect()->route($this->routeNameFor($course), ['course' => $course]);
    }

    private function routeNameFor(Course $course): string
    {
        return match ($course->state) {
            CourseState::CREATED => 'admin.courses.wizard.quarters',
            CourseState::QUARTERS_CONFIGURED => 'admin.courses.wizard.decisions',
            CourseState::DECISIONS_CONFIGURED => 'admin.courses.wizard.industry',
            CourseState::DEMAND_GENERATED => 'admin.courses.wizard.faculty',
            CourseState::FACULTY_ASSIGNED => 'admin.courses.wizard.deploy',
            default => 'admin.courses.show',
        };
    }
}
