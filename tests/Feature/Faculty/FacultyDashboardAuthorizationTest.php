<?php

use App\Enums\RoleName;
use App\Livewire\Faculty\Dashboard;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function facultyDashboardAuthorizationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

it('allows faculty users to access the dashboard route', function () {
    $this->actingAs(facultyDashboardAuthorizationUser(RoleName::FACULTY))
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Faculty Dashboard');
});

it('denies students from the faculty dashboard', function () {
    $this->actingAs(facultyDashboardAuthorizationUser(RoleName::STUDENT))
        ->get(route('faculty.dashboard'))
        ->assertForbidden();
});

it('denies admin only users without faculty permission from the faculty dashboard', function () {
    $this->actingAs(facultyDashboardAuthorizationUser(RoleName::ADMIN))
        ->get(route('faculty.dashboard'))
        ->assertForbidden();
});

it('allows multi-role admin faculty users to access the faculty dashboard', function () {
    $user = facultyDashboardAuthorizationUser(RoleName::ADMIN, RoleName::FACULTY);

    $this->actingAs($user)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Faculty Dashboard');

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertOk()
        ->assertSee('My Courses');
});

