<?php

namespace App\Livewire\Admin\Courses\Wizard;

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\User;
use App\Support\CourseWizard\CourseWizardNavigator;
use App\Support\CourseWizard\CourseWizardStateChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class FacultySelectionStep extends Component
{
    public Course $course;

    public string $primary_faculty_user_id = '';

    /**
     * @var array<int, string>
     */
    public array $co_faculty_user_ids = [];

    public function mount(Course $course): mixed
    {
        $this->course = $course->load(['facultyAssignments']);

        if (app(CourseWizardStateChecker::class)->shouldExitWizard($this->course)) {
            return $this->redirect(app(CourseWizardNavigator::class)->fallbackRoute(), navigate: false);
        }

        if ($this->course->state === CourseState::CREATED) {
            return $this->redirectRoute('admin.courses.wizard.quarters', ['course' => $this->course], navigate: false);
        }

        if ($this->course->state === CourseState::QUARTERS_CONFIGURED) {
            return $this->redirectRoute('admin.courses.wizard.decisions', ['course' => $this->course], navigate: false);
        }

        if ($this->course->state === CourseState::DECISIONS_CONFIGURED) {
            return $this->redirectRoute('admin.courses.wizard.industry', ['course' => $this->course], navigate: false);
        }

        if (! in_array($this->course->state, [CourseState::DEMAND_GENERATED, CourseState::FACULTY_ASSIGNED], true)) {
            return $this->redirectRoute('admin.courses.wizard.deploy', ['course' => $this->course], navigate: false);
        }

        $this->primary_faculty_user_id = (string) ($this->course->primary_faculty_user_id
            ?? $this->course->facultyAssignments->firstWhere('role', 'primary')?->user_id
            ?? '');

        $this->co_faculty_user_ids = $this->course->facultyAssignments
            ->where('role', 'co')
            ->pluck('user_id')
            ->map(fn ($id): string => (string) $id)
            ->values()
            ->all();

        return null;
    }

    public function save()
    {
        $data = $this->validate();
        $admin = auth()->user();
        $primaryFacultyId = (string) $data['primary_faculty_user_id'];
        $coFacultyIds = collect($data['co_faculty_user_ids'] ?? [])
            ->map(fn ($id): string => (string) $id)
            ->filter(fn (string $id): bool => $id !== '' && $id !== $primaryFacultyId)
            ->unique()
            ->values();

        DB::transaction(function () use ($admin, $primaryFacultyId, $coFacultyIds): void {
            $this->course->forceFill([
                'primary_faculty_user_id' => $primaryFacultyId,
            ])->save();

            CourseFaculty::query()
                ->where('course_id', $this->course->id)
                ->where('role', 'primary')
                ->where('user_id', '!=', $primaryFacultyId)
                ->delete();

            $this->saveFacultyAssignment($primaryFacultyId, 'primary', (string) $admin->id);

            CourseFaculty::query()
                ->where('course_id', $this->course->id)
                ->where('role', 'co')
                ->whereNotIn('user_id', $coFacultyIds->all())
                ->delete();

            foreach ($coFacultyIds as $coFacultyId) {
                $this->saveFacultyAssignment($coFacultyId, 'co', (string) $admin->id);
            }
        });

        if ($this->course->refresh()->state === CourseState::DEMAND_GENERATED) {
            $this->course->advanceToFacultyAssigned(auth()->user(), 'Faculty assigned');
        }

        return $this->redirectRoute('admin.courses.wizard.deploy', ['course' => $this->course], navigate: false);
    }

    public function render()
    {
        return view('livewire.admin.courses.wizard.faculty-selection-step', [
            'facultyUsers' => $this->facultyUsers(),
        ]);
    }

    private function saveFacultyAssignment(string $facultyUserId, string $role, string $adminUserId): void
    {
        $assignment = CourseFaculty::query()->firstOrNew([
            'course_id' => $this->course->id,
            'user_id' => $facultyUserId,
        ]);

        if (! $assignment->exists) {
            $assignment->added_by_admin_id = $adminUserId;
            $assignment->added_at = now();
        }

        $assignment->role = $role;
        $assignment->save();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'primary_faculty_user_id' => ['required', 'string', Rule::exists('users', 'id'), $this->facultyRoleRule()],
            'co_faculty_user_ids' => ['array'],
            'co_faculty_user_ids.*' => ['string', 'distinct', Rule::exists('users', 'id'), $this->facultyRoleRule()],
        ];
    }

    /**
     * @return Collection<int, User>
     */
    private function facultyUsers()
    {
        return User::query()
            ->role(RoleName::FACULTY->value)
            ->orderBy('name')
            ->orderBy('email')
            ->get(['id', 'name', 'email']);
    }

    private function facultyRoleRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! User::query()->whereKey($value)->whereHas('roles', fn ($query) => $query->where('name', RoleName::FACULTY->value))->exists()) {
                $fail('The selected user must have the faculty role.');
            }
        };
    }
}


