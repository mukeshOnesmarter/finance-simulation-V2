<?php

use App\Enums\RoleName;
use App\Models\User;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
});

function adminDashboardAuthorizationUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('allows super admins to access the admin dashboard', function () {
    $this->actingAs(adminDashboardAuthorizationUser(RoleName::SUPER_ADMIN))
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Dashboard');
});

it('denies faculty access to the admin dashboard', function () {
    $this->actingAs(adminDashboardAuthorizationUser(RoleName::FACULTY))
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

it('denies student access to the admin dashboard', function () {
    $this->actingAs(adminDashboardAuthorizationUser(RoleName::STUDENT))
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});
