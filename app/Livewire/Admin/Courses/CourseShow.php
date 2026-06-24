<?php

namespace App\Livewire\Admin\Courses;

use App\Enums\PermissionName;
use App\Models\Course;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

#[Layout('layouts.admin')]
class CourseShow extends Component
{
    public Course $course;

    public function mount(Course $course): void
    {
        $this->authorizeCourseAccess();

        $this->course = $course->load([
            'institution',
            'scenario.product',
            'quarters' => fn ($query) => $query->orderBy('quarter_number'),
            'decisionEnablements.scenarioDecisionCategory',
            'primaryFaculty',
            'facultyAssignments.user',
            'firms' => fn ($query) => $query->orderBy('firm_number'),
        ]);
    }

    public function render()
    {
        return view('livewire.admin.courses.course-show', [
            'coFaculty' => $this->coFacultyUsers(),
            'decisionSummary' => $this->decisionEnablementSummary(),
            'activities' => $this->courseActivities(),
        ]);
    }

    public function prettyJson(mixed $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    /**
     * @return Collection<int, \App\Models\User>
     */
    private function coFacultyUsers(): Collection
    {
        return $this->course->facultyAssignments
            ->where('role', 'co')
            ->pluck('user')
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, array{quarter_number: int, enabled: int, read_only: int, total: int}>
     */
    private function decisionEnablementSummary(): Collection
    {
        return $this->course->decisionEnablements
            ->groupBy('quarter_number')
            ->sortKeys()
            ->map(fn (Collection $records, int|string $quarterNumber): array => [
                'quarter_number' => (int) $quarterNumber,
                'enabled' => $records->where('enabled', true)->count(),
                'read_only' => $records->where('read_only', true)->count(),
                'total' => $records->count(),
            ])
            ->values();
    }

    private function courseActivities(): Collection
    {
        return Activity::query()
            ->with('causer')
            ->where('subject_type', Course::class)
            ->where('subject_id', (string) $this->course->id)
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get();
    }

    private function authorizeCourseAccess(): void
    {
        $user = Auth::user();

        abort_unless(
            $user?->can(PermissionName::COURSES_MANAGE->value)
                || $user?->can(PermissionName::PLATFORM_MANAGE->value),
            403
        );
    }
}
