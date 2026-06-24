<?php

namespace App\Livewire\Admin\Courses;

use App\Enums\CourseState;
use App\Enums\PermissionName;
use App\Models\Course;
use App\Models\Institution;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
class CourseIndex extends Component
{
    use WithPagination;

    #[Url(except: 'all')]
    public string $stateFilter = 'all';

    #[Url(except: 'all')]
    public string $institutionFilter = 'all';

    #[Url(except: 'created_at')]
    public string $sortField = 'created_at';

    #[Url(except: 'desc')]
    public string $sortDirection = 'desc';

    /**
     * @var array<int, string>
     */
    private array $sortableFields = ['name', 'institution', 'scenario', 'state', 'created_at'];

    public function mount(): void
    {
        $this->authorizeCourseAccess();
    }

    public function updatedStateFilter(): void
    {
        $this->resetPage();
    }

    public function updatedInstitutionFilter(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, $this->sortableFields, true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }

        $this->resetPage();
    }

    public function render()
    {
        return view('livewire.admin.courses.course-index', [
            'courses' => $this->courses(),
            'states' => CourseState::cases(),
            'institutions' => Institution::query()->where('active', true)->orderBy('name')->get(),
        ]);
    }

    private function courses(): LengthAwarePaginator
    {
        $query = Course::query()
            ->with(['institution', 'scenario', 'primaryFaculty'])
            ->leftJoin('institutions', 'institutions.id', '=', 'courses.institution_id')
            ->leftJoin('scenarios', 'scenarios.id', '=', 'courses.scenario_id')
            ->select('courses.*')
            ->when($this->stateFilter !== 'all', fn (Builder $query) => $query->where('courses.state', $this->stateFilter))
            ->when($this->institutionFilter !== 'all', fn (Builder $query) => $query->where('courses.institution_id', $this->institutionFilter));

        match ($this->sortField) {
            'institution' => $query->orderBy('institutions.name', $this->sortDirection)->orderBy('courses.name'),
            'scenario' => $query->orderBy('scenarios.name', $this->sortDirection)->orderBy('courses.name'),
            'name' => $query->orderBy('courses.name', $this->sortDirection),
            'state' => $query->orderBy('courses.state', $this->sortDirection)->orderBy('courses.name'),
            default => $query->orderBy('courses.created_at', $this->sortDirection)->orderBy('courses.name'),
        };

        return $query->paginate(25);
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

