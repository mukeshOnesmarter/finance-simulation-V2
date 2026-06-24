<?php

namespace App\Livewire\Admin;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

#[Layout('layouts.admin')]
class Dashboard extends Component
{
    public function mount(): void
    {
        $this->authorizeDashboardAccess();
    }

    public function render()
    {
        return view('livewire.admin.dashboard', [
            'recentCourses' => Course::query()
                ->with(['institution', 'scenario', 'primaryFaculty'])
                ->latest('created_at')
                ->latest('id')
                ->limit(5)
                ->get(),
            'activeInstitutionCount' => Institution::query()->where('active', true)->count(),
            'totalInstitutionCount' => Institution::query()->count(),
            'facultyCount' => User::role(RoleName::FACULTY->value)->count(),
            'recentActivities' => Activity::query()
                ->with('causer')
                ->latest('created_at')
                ->latest('id')
                ->limit(10)
                ->get(),
            'facultyUsersUrl' => route('admin.users.index', ['roleFilter' => RoleName::FACULTY->value]),
        ]);
    }

    private function authorizeDashboardAccess(): void
    {
        $user = Auth::user();

        abort_unless(
            $user?->can(PermissionName::PLATFORM_MANAGE->value)
                || $user?->can(PermissionName::COURSES_MANAGE->value)
                || $user?->can(PermissionName::INSTITUTIONS_MANAGE->value)
                || $user?->can(PermissionName::PRODUCTS_MANAGE->value)
                || $user?->can(PermissionName::SCENARIOS_MANAGE->value),
            403
        );
    }
}
