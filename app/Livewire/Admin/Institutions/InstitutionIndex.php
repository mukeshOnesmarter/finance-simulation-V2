<?php

namespace App\Livewire\Admin\Institutions;

use App\Enums\PermissionName;
use App\Models\Institution;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
class InstitutionIndex extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $activeFilter = 'all';

    #[Url(except: 'name')]
    public string $sortField = 'name';

    #[Url(except: 'asc')]
    public string $sortDirection = 'asc';

    /**
     * @var array<int, string>
     */
    private array $sortableFields = ['name', 'active', 'created_at'];

    public function mount(): void
    {
        $this->authorizeInstitutionsAccess();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedActiveFilter(): void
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

    public function activate(string $institutionId): void
    {
        $this->setActiveState($institutionId, true, 'activated');
    }

    public function deactivate(string $institutionId): void
    {
        $this->setActiveState($institutionId, false, 'deactivated');
    }

    public function render()
    {
        return view('livewire.admin.institutions.institution-index', [
            'institutions' => $this->institutions(),
        ]);
    }

    private function institutions(): LengthAwarePaginator
    {
        return Institution::query()
            ->when($this->search !== '', function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    $query->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('contact_email', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->activeFilter === 'active', fn (Builder $query) => $query->where('active', true))
            ->when($this->activeFilter === 'inactive', fn (Builder $query) => $query->where('active', false))
            ->orderBy($this->sortField, $this->sortDirection)
            ->orderBy('name')
            ->paginate(10);
    }

    private function setActiveState(string $institutionId, bool $active, string $event): void
    {
        $this->authorizeInstitutionsAccess();

        $institution = Institution::query()->findOrFail($institutionId);
        $institution->forceFill(['active' => $active])->save();

        activity('institution')
            ->performedOn($institution)
            ->causedBy(Auth::user())
            ->log($event);
    }

    private function authorizeInstitutionsAccess(): void
    {
        $user = Auth::user();

        abort_unless(
            $user?->can(PermissionName::INSTITUTIONS_MANAGE->value)
                || $user?->can(PermissionName::PLATFORM_MANAGE->value),
            403
        );
    }
}

