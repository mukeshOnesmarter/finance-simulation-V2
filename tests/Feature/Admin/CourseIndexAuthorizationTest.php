<?php

use App\Enums\RoleName;
use App\Models\User;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
});

function courseIndexAuthorizationUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('denies faculty access to the course admin list', function () {
    $this->actingAs(courseIndexAuthorizationUser(RoleName::FACULTY))
        ->get(route('admin.courses.index'))
        ->assertForbidden();
});

it('denies student access to the course admin list', function () {
    $this->actingAs(courseIndexAuthorizationUser(RoleName::STUDENT))
        ->get(route('admin.courses.index'))
        ->assertForbidden();
});
