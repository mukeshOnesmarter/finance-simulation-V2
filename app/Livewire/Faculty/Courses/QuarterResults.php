<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\CourseQuarterState;
use App\Enums\PermissionName;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class QuarterResults extends Component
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
        $this->course = $this->loadCourse($course);
        $this->quarter = $this->loadQuarter($quarter);
    }

    public function render()
    {
        $isClosed = $this->quarter->state === CourseQuarterState::CLOSED;
        $verificationRows = $isClosed ? $this->verificationRows() : collect();
        $engineResults = $isClosed ? $this->engineResultsByFirm() : collect();
        $generatedAtValues = $engineResults->pluck('generated_at')->filter()->sort();
        $generatedByUsers = $engineResults
            ->pluck('generatedBy.name')
            ->filter()
            ->unique()
            ->values();

        return view('livewire.faculty.courses.quarter-results', [
            'isClosed' => $isClosed,
            'firmCount' => $this->course->firms->count(),
            'engineResultCount' => $engineResults->count(),
            'missingResultCount' => $isClosed
                ? $verificationRows->where('status', 'Missing')->count()
                : 0,
            'earliestGeneratedAt' => $generatedAtValues->first(),
            'latestGeneratedAt' => $generatedAtValues->last(),
            'generatedByUsers' => $generatedByUsers,
            'verificationRows' => $verificationRows,
        ]);
    }

    private function loadCourse(Course $course): Course
    {
        return $course->load([
            'institution',
            'scenario.product',
            'firms' => fn ($query) => $query->orderBy('firm_number'),
            'facultyAssignments.user',
        ]);
    }

    private function loadQuarter(CourseQuarter $quarter): CourseQuarter
    {
        return $quarter->load(['closedByFaculty']);
    }

    /**
     * @return Collection<string, EngineResult>
     */
    private function engineResultsByFirm(): Collection
    {
        return EngineResult::query()
            ->where('course_quarter_id', $this->quarter->id)
            ->with('generatedBy')
            ->get()
            ->keyBy('firm_id');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function verificationRows(): Collection
    {
        $engineResults = $this->engineResultsByFirm();

        return $this->course->firms
            ->map(function ($firm) use ($engineResults): array {
                $engineResult = $engineResults->get($firm->id);
                $fieldCount = $engineResult === null ? null : count($engineResult->results ?? []);
                $status = match (true) {
                    $engineResult === null => 'Missing',
                    $fieldCount !== count(ManufacturingCFEngine::FIELD_KEYS) => 'Invalid field count',
                    default => 'Complete',
                };

                return [
                    'firm' => $firm,
                    'engineResult' => $engineResult,
                    'fieldCount' => $fieldCount,
                    'status' => $status,
                ];
            })
            ->values();
    }
}
