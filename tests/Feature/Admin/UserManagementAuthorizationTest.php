<?php

use App\Enums\RoleName;
use App\Models\User;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
});

function userManagementAuthorizationUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('denies faculty access to user admin routes', function () {
    $this->actingAs(userManagementAuthorizationUser(RoleName::FACULTY));

    $this->get(route('admin.users.index'))->assertForbidden();
    $this->get(route('admin.users.create'))->assertForbidden();
});

it('denies student access to user admin routes', function () {
    $this->actingAs(userManagementAuthorizationUser(RoleName::STUDENT));

    $this->get(route('admin.users.index'))->assertForbidden();
    $this->get(route('admin.users.create'))->assertForbidden();
});
