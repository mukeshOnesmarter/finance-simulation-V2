<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Admin\Dashboard;
use App\Models\Course;
use App\Models\Institution;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
});

function adminDashboardUser(RoleName $role = RoleName::ADMIN): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('loads the admin dashboard for admins', function () {
    $this->actingAs(adminDashboardUser())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSee('Recent Courses')
        ->assertSee('Institutions Count')
        ->assertSee('Faculty Count')
        ->assertSee('Recent Activity');
});

it('renders the explicit admin dashboard route consistently', function () {
    $this->actingAs(adminDashboardUser())
        ->get(route('admin.dashboard.explicit'))
        ->assertOk()
        ->assertSee('Dashboard');
});

it('shows the latest five courses ordered newest first', function () {
    foreach (range(1, 6) as $index) {
        Course::factory()->create([
            'name' => 'Dashboard Course '.$index,
            'state' => CourseState::CREATED,
            'created_at' => now()->subDays(6 - $index),
        ]);
    }

    $this->actingAs(adminDashboardUser());

    Livewire::test(Dashboard::class)
        ->assertSeeInOrder([
            'Dashboard Course 6',
            'Dashboard Course 5',
            'Dashboard Course 4',
            'Dashboard Course 3',
            'Dashboard Course 2',
        ])
        ->assertDontSee('Dashboard Course 1');
});

it('shows active and total institution counts', function () {
    Institution::factory()->count(2)->create(['active' => true]);
    Institution::factory()->create(['active' => false]);

    $this->actingAs(adminDashboardUser());

    Livewire::test(Dashboard::class)
        ->assertSee('Active')
        ->assertSee('2')
        ->assertSee('Total')
        ->assertSee('3');
});

it('counts faculty users through Spatie roles', function () {
    User::factory()->count(3)->create()->each->assignRole(RoleName::FACULTY->value);
    User::factory()->create()->assignRole(RoleName::STUDENT->value);

    $this->actingAs(adminDashboardUser());

    Livewire::test(Dashboard::class)
        ->assertSee('Users with faculty role')
        ->assertSee('3');
});

it('shows the latest ten activity records ordered newest first', function () {
    foreach (range(1, 11) as $index) {
        activity('dashboard_test')->log($index === 1 ? 'Oldest dashboard activity' : 'Dashboard Activity '.str_pad((string) $index, 2, '0', STR_PAD_LEFT));

        Activity::query()
            ->latest('id')
            ->firstOrFail()
            ->update(['created_at' => now()->subMinutes(11 - $index)]);
    }

    $this->actingAs(adminDashboardUser());

    Livewire::test(Dashboard::class)
        ->assertSeeInOrder([
            'Dashboard Activity 11',
            'Dashboard Activity 10',
            'Dashboard Activity 09',
            'Dashboard Activity 08',
            'Dashboard Activity 07',
            'Dashboard Activity 06',
            'Dashboard Activity 05',
            'Dashboard Activity 04',
            'Dashboard Activity 03',
            'Dashboard Activity 02',
        ])
        ->assertDontSee('Oldest dashboard activity');
});

it('displays causer details when an activity causer exists', function () {
    $causer = User::factory()->create([
        'name' => 'Activity Admin',
        'email' => 'activity-admin@example.test',
    ]);

    activity('dashboard_causer')
        ->causedBy($causer)
        ->log('Caused activity');

    $this->actingAs(adminDashboardUser());

    Livewire::test(Dashboard::class)
        ->assertSee('Caused activity')
        ->assertSee('Activity Admin')
        ->assertSee('activity-admin@example.test');
});

it('handles null activity causers gracefully', function () {
    activity('dashboard_system')->log('System activity');

    $this->actingAs(adminDashboardUser());

    Livewire::test(Dashboard::class)
        ->assertSee('System activity')
        ->assertSee('System');
});

it('renders an empty activity log state gracefully', function () {
    $this->actingAs(adminDashboardUser());

    Livewire::test(Dashboard::class)
        ->assertSee('No activity has been recorded yet.');
});

it('renders dashboard links for courses institutions and faculty users', function () {
    $this->actingAs(adminDashboardUser())
        ->get(route('admin.dashboard'))
        ->assertSee('/admin/courses', false)
        ->assertSee('/admin/institutions/create', false)
        ->assertSee('/admin/users?roleFilter=faculty', false);
});


