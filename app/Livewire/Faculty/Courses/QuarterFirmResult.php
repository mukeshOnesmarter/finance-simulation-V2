<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\CourseQuarterState;
use App\Enums\PermissionName;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class QuarterFirmResult extends Component
{
    public Course $course;

    public CourseQuarter $quarter;

    public Firm $firm;

    public string $currentFacultyRole;

    public function mount(Course $course, CourseQuarter $quarter, Firm $firm): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);
        abort_unless($quarter->course_id === $course->id, 403);
        abort_unless($firm->course_id === $course->id, 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->currentFacultyRole = $assignment->role;
        $this->course = $this->loadCourse($course);
        $this->quarter = $this->loadQuarter($quarter);
        $this->firm = $firm;
    }

    public function render()
    {
        $isClosed = $this->quarter->state === CourseQuarterState::CLOSED;
        $engineResult = $isClosed ? $this->engineResult() : null;
        $fieldCount = $engineResult === null ? null : count($engineResult->results ?? []);
        $status = match (true) {
            ! $isClosed => 'Unavailable',
            $engineResult === null => 'Missing',
            $fieldCount !== count(ManufacturingCFEngine::FIELD_KEYS) => 'Invalid field count',
            default => 'Complete',
        };

        return view('livewire.faculty.courses.quarter-firm-result', [
            'isClosed' => $isClosed,
            'engineResult' => $engineResult,
            'fieldCount' => $fieldCount,
            'status' => $status,
            'sections' => $engineResult === null ? collect() : $this->sections($engineResult),
        ]);
    }

    private function loadCourse(Course $course): Course
    {
        return $course->load(['institution', 'scenario.product', 'facultyAssignments.user']);
    }

    private function loadQuarter(CourseQuarter $quarter): CourseQuarter
    {
        return $quarter->load(['closedByFaculty']);
    }

    private function engineResult(): ?EngineResult
    {
        return EngineResult::query()
            ->where('course_quarter_id', $this->quarter->id)
            ->where('firm_id', $this->firm->id)
            ->with('generatedBy')
            ->first();
    }

    /**
     * @return Collection<string, array{label: string, rows: Collection<int, array{key: string, value: mixed}>}>
     */
    private function sections(EngineResult $engineResult): Collection
    {
        $results = $engineResult->results ?? [];

        return collect([
            'is_' => 'Income Statement',
            'bs_' => 'Balance Sheet',
            'cf_' => 'Cash Flow',
            'n2_' => 'Note 2',
            'n3_' => 'Note 3',
            'n4_' => 'Note 4',
            'n5_' => 'Note 5',
            'n6_' => 'Note 6',
        ])->mapWithKeys(function (string $label, string $prefix) use ($results): array {
            $rows = collect(ManufacturingCFEngine::FIELD_KEYS)
                ->filter(fn (string $key): bool => str_starts_with($key, $prefix))
                ->map(fn (string $key): array => [
                    'key' => $key,
                    'value' => $results[$key] ?? null,
                ])
                ->values();

            return [$prefix => [
                'label' => $label,
                'rows' => $rows,
            ]];
        });
    }
}
