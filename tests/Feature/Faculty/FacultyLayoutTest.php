<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Support\Faculty\FacultyNavigation;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function facultyLayoutUser(array $roles = [RoleName::FACULTY]): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

it('loads the faculty dashboard for faculty', function () {
    $this->actingAs(facultyLayoutUser())
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Faculty Dashboard')
        ->assertSee('My Courses')
        ->assertSee('Recent Notifications')
        ->assertSee('Pending Actions')
        ->assertSee('Recent Activity');
});

it('loads the faculty courses list for faculty', function () {
    $this->actingAs(facultyLayoutUser())
        ->get(route('faculty.courses.index'))
        ->assertOk()
        ->assertSee('My Courses')
        ->assertSee('State')
        ->assertSee('Faculty role');
});

it('loads the faculty notification inbox for faculty', function () {
    $this->actingAs(facultyLayoutUser())
        ->get(route('faculty.notifications.index'))
        ->assertOk()
        ->assertSee('Notifications')
        ->assertSee('Notification Inbox');
});

it('shows faculty navigation without admin-only navigation links', function () {
    $this->actingAs(facultyLayoutUser())
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSee('My Courses')
        ->assertSee('Notifications')
        ->assertSee('Log Out')
        ->assertDontSee('Institutions')
        ->assertDontSee('Products')
        ->assertDontSee('Scenarios')
        ->assertDontSee('Admin Users')
        ->assertDontSee('Course setup')
        ->assertDontSee('Save and continue');
});

it('keeps faculty navigation definitions in one support class', function () {
    expect(FacultyNavigation::items())
        ->toHaveCount(3)
        ->sequence(
            fn ($item) => $item->label->toBe('Dashboard')->route->toBe('faculty.dashboard'),
            fn ($item) => $item->label->toBe('My Courses')->route->toBe('faculty.courses.index'),
            fn ($item) => $item->label->toBe('Notifications')->route->toBe('faculty.notifications.index'),
        );
});

it('shows the role switcher placeholder for multi-role faculty users', function () {
    $this->actingAs(facultyLayoutUser([RoleName::ADMIN, RoleName::FACULTY]))
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Multiple role contexts available.')
        ->assertSee('Role switching will be available in a later phase.')
        ->assertSee(RoleName::ADMIN->value)
        ->assertSee(RoleName::FACULTY->value);
});



