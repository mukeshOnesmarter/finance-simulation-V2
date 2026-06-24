<?php

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function facultyNavigationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

it('denies students from faculty routes', function (string $routeName) {
    $this->actingAs(facultyNavigationUser(RoleName::STUDENT))
        ->get(route($routeName))
        ->assertForbidden();
})->with([
    'faculty.dashboard',
    'faculty.courses.index',
    'faculty.notifications.index',
]);

it('denies admin-only users without faculty course view permission from faculty routes', function (string $routeName) {
    $this->actingAs(facultyNavigationUser(RoleName::ADMIN))
        ->get(route($routeName))
        ->assertForbidden();
})->with([
    'faculty.dashboard',
    'faculty.courses.index',
    'faculty.notifications.index',
]);

it('allows multi-role users with faculty permission to access faculty routes', function (string $routeName) {
    $this->actingAs(facultyNavigationUser(RoleName::ADMIN, RoleName::FACULTY))
        ->get(route($routeName))
        ->assertOk();
})->with([
    'faculty.dashboard',
    'faculty.courses.index',
    'faculty.notifications.index',
]);

it('does not break existing admin routes', function () {
    $this->actingAs(facultyNavigationUser(RoleName::ADMIN))
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Dashboard');
});


