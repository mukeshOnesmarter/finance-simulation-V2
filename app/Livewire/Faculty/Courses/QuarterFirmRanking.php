<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\CourseQuarterState;
use App\Enums\PermissionName;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Support\Analytics\FacultyFirmRankingBuilder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class QuarterFirmRanking extends Component
{
    public Course $course;

    public CourseQuarter $quarter;

    public string $currentFacultyRole;

    public string $metric = 'net_income';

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

    public function updatedMetric(): void
    {
        if (! array_key_exists($this->metric, FacultyFirmRankingBuilder::SUPPORTED_METRICS)) {
            $this->metric = 'net_income';
        }
    }

    public function render(FacultyFirmRankingBuilder $builder)
    {
        $isClosed = $this->quarter->state === CourseQuarterState::CLOSED;
        $rankings = $isClosed
            ? $builder->build($this->quarter, $this->course->firms, $this->engineResults(), $this->metric)
            : [
                'metric' => $this->metric,
                'metric_label' => FacultyFirmRankingBuilder::SUPPORTED_METRICS[$this->metric] ?? FacultyFirmRankingBuilder::SUPPORTED_METRICS['net_income'],
                'rows' => [],
                'summary' => [
                    'firm_count' => $this->course->firms->count(),
                    'ranked_count' => 0,
                    'missing_count' => 0,
                    'invalid_count' => 0,
                ],
                'supported_metrics' => FacultyFirmRankingBuilder::SUPPORTED_METRICS,
            ];

        if ($this->metric !== $rankings['metric']) {
            $this->metric = $rankings['metric'];
        }

        return view('livewire.faculty.courses.quarter-firm-ranking', [
            'isClosed' => $isClosed,
            'rankings' => $rankings,
        ]);
    }

    private function engineResults()
    {
        return EngineResult::query()
            ->where('course_quarter_id', $this->quarter->id)
            ->get();
    }
}
