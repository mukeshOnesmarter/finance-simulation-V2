<?php

namespace App\Livewire\Admin\Users;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
class UserIndex extends Component
{
    use WithPagination;

    #[Url(except: 'all')]
    public string $roleFilter = 'all';

    #[Url(except: 'all')]
    public string $activeFilter = 'all';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'created_at')]
    public string $sortField = 'created_at';

    #[Url(except: 'desc')]
    public string $sortDirection = 'desc';

    /**
     * @var array<int, string>
     */
    private array $sortableFields = ['name', 'email', 'created_at'];

    public function mount(): void
    {
        $this->authorizeUserAccess();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedActiveFilter(): void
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

    public function render()
    {
        return view('livewire.admin.users.user-index', [
            'users' => $this->users(),
            'roleOptions' => [RoleName::ADMIN, RoleName::FACULTY, RoleName::STUDENT],
        ]);
    }

    private function users(): LengthAwarePaginator
    {
        return User::query()
            ->with('roles')
            ->when($this->search !== '', function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    $query->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('email', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->roleFilter !== 'all', fn (Builder $query) => $query->role($this->roleFilter))
            ->when($this->activeFilter === 'active', fn (Builder $query) => $query->whereNotNull('email_verified_at'))
            ->when($this->activeFilter === 'inactive', fn (Builder $query) => $query->whereNull('email_verified_at'))
            ->orderBy($this->sortField, $this->sortDirection)
            ->orderBy('name')
            ->paginate(25);
    }

    private function authorizeUserAccess(): void
    {
        abort_unless(Auth::user()?->can(PermissionName::PLATFORM_MANAGE->value), 403);
    }
}
