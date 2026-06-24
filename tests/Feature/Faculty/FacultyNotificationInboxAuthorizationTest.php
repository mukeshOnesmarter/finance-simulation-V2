<?php

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function facultyNotificationInboxAuthorizationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

it('allows faculty users to access the notification inbox', function () {
    $this->actingAs(facultyNotificationInboxAuthorizationUser(RoleName::FACULTY))
        ->get(route('faculty.notifications.index'))
        ->assertOk()
        ->assertSee('Notification Inbox');
});

it('denies students and admin-only users', function (RoleName $role) {
    $this->actingAs(facultyNotificationInboxAuthorizationUser($role))
        ->get(route('faculty.notifications.index'))
        ->assertForbidden();
})->with([
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('allows multi-role admin faculty users with faculty permission', function () {
    $this->actingAs(facultyNotificationInboxAuthorizationUser(RoleName::ADMIN, RoleName::FACULTY))
        ->get(route('faculty.notifications.index'))
        ->assertOk()
        ->assertSee('Notification Inbox');
});
