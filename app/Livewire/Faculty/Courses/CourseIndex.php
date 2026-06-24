<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\CourseState;
use App\Enums\PermissionName;
use App\Models\Course;
use App\Support\Faculty\FacultyCourseActionResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.faculty')]
class CourseIndex extends Component
{
    use WithPagination;

    #[Url(except: 'all')]
    public string $stateFilter = 'all';

    #[Url(except: 'all')]
    public string $roleFilter = 'all';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'deployed_to_faculty_at')]
    public string $sortField = 'deployed_to_faculty_at';

    #[Url(except: 'desc')]
    public string $sortDirection = 'desc';

    /**
     * @var array<int, string>
     */
    private array $sortableFields = ['name', 'institution', 'scenario', 'state', 'deployed_to_faculty_at'];

    public function mount(): void
    {
        abort_unless(Auth::user()?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);
    }

    public function updatedStateFilter(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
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

    public function render(FacultyCourseActionResolver $actionResolver)
    {
        return view('livewire.faculty.courses.course-index', [
            'courses' => $this->courses(),
            'states' => CourseState::cases(),
            'actionResolver' => $actionResolver,
        ]);
    }

    private function courses(): LengthAwarePaginator
    {
        $query = Course::query()
            ->select('courses.*', 'course_faculty.role as faculty_role')
            ->join('course_faculty', function ($join): void {
                $join->on('course_faculty.course_id', '=', 'courses.id')
                    ->where('course_faculty.user_id', '=', Auth::id());
            })
            ->with(['institution', 'scenario']);

        $this->applyFilters($query);
        $this->applySorting($query);

        return $query->paginate(25);
    }

    private function applyFilters(Builder $query): void
    {
        if ($this->stateFilter !== 'all') {
            $query->where('courses.state', $this->stateFilter);
        }

        if (in_array($this->roleFilter, ['primary', 'co'], true)) {
            $query->where('course_faculty.role', $this->roleFilter);
        }

        $search = trim($this->search);

        if ($search !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $query->where('courses.name', 'like', "%{$search}%")
                    ->orWhereHas('institution', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('scenario', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"));
            });
        }
    }

    private function applySorting(Builder $query): void
    {
        $direction = $this->sortDirection === 'asc' ? 'asc' : 'desc';

        match ($this->sortField) {
            'name' => $query->orderBy('courses.name', $direction),
            'institution' => $query
                ->leftJoin('institutions as sort_institutions', 'sort_institutions.id', '=', 'courses.institution_id')
                ->orderBy('sort_institutions.name', $direction),
            'scenario' => $query
                ->leftJoin('scenarios as sort_scenarios', 'sort_scenarios.id', '=', 'courses.scenario_id')
                ->orderBy('sort_scenarios.name', $direction),
            'state' => $query->orderBy('courses.state', $direction),
            default => $query->orderBy('courses.deployed_to_faculty_at', $direction),
        };

        if ($this->sortField === 'deployed_to_faculty_at') {
            $query->orderBy('courses.created_at', 'desc');
        } else {
            $query->orderBy('courses.deployed_to_faculty_at', 'desc')
                ->orderBy('courses.created_at', 'desc');
        }

        $query->orderBy('courses.id');
    }
}

