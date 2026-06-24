<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\CourseQuarterState;
use App\Enums\PermissionName;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\FirmQuarterDecision;
use App\Support\Analytics\FacultyDecisionImpactBuilder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class QuarterDecisionImpactReview extends Component
{
    public Course $course;

    public CourseQuarter $quarter;

    public string $currentFacultyRole;

    public function mount(Course $course, CourseQuarter $quarter): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);
        abort_unless($quarter->course_id === $course->id, 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->currentFacultyRole = $assignment->role;
        $this->course = $course->load([
            'institution',
            'scenario.product',
            'facultyAssignments.user',
            'firms' => fn ($query) => $query->orderBy('firm_number'),
        ]);
        $this->quarter = $quarter->load(['closedByFaculty']);
    }

    public function render(FacultyDecisionImpactBuilder $builder)
    {
        $isClosed = $this->quarter->state === CourseQuarterState::CLOSED;
        $impact = $isClosed
            ? $builder->build($this->quarter, $this->course->firms, $this->firmQuarterDecisions(), $this->engineResults())
            : [
                'summary' => [
                    'firm_count' => $this->course->firms->count(),
                    'result_count' => 0,
                    'decision_count' => 0,
                    'missing_result_count' => 0,
                    'missing_decision_count' => 0,
                ],
                'firm_rows' => [],
            ];

        return view('livewire.faculty.courses.quarter-decision-impact-review', [
            'isClosed' => $isClosed,
            'impact' => $impact,
        ]);
    }

    private function engineResults()
    {
        return EngineResult::query()
            ->where('course_quarter_id', $this->quarter->id)
            ->get();
    }

    private function firmQuarterDecisions()
    {
        return FirmQuarterDecision::query()
            ->where('course_quarter_id', $this->quarter->id)
            ->get();
    }
}
