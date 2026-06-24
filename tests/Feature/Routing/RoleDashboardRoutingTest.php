<?php

use App\Enums\RoleName;
use App\Models\User;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
});

function userWithRoles(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

it('redirects guests away from role dashboards', function (string $path) {
    $this->get($path)->assertRedirect('/login');
})->with([
    '/dashboard',
    '/admin',
    '/faculty',
    '/student',
]);

it('redirects super admins from dashboard to admin', function () {
    $this->actingAs(userWithRoles(RoleName::SUPER_ADMIN))
        ->get('/dashboard')
        ->assertRedirect(route('admin.dashboard', absolute: false));
});

it('redirects admins from dashboard to admin', function () {
    $this->actingAs(userWithRoles(RoleName::ADMIN))
        ->get('/dashboard')
        ->assertRedirect(route('admin.dashboard', absolute: false));
});

it('redirects faculty from dashboard to faculty', function () {
    $this->actingAs(userWithRoles(RoleName::FACULTY))
        ->get('/dashboard')
        ->assertRedirect(route('faculty.dashboard', absolute: false));
});

it('redirects students from dashboard to student', function () {
    $this->actingAs(userWithRoles(RoleName::STUDENT))
        ->get('/dashboard')
        ->assertRedirect(route('student.dashboard', absolute: false));
});

it('prioritizes admin over faculty for dashboard redirects', function () {
    $this->actingAs(userWithRoles(RoleName::ADMIN, RoleName::FACULTY))
        ->get('/dashboard')
        ->assertRedirect(route('admin.dashboard', absolute: false));
});

it('prioritizes faculty over student for dashboard redirects', function () {
    $this->actingAs(userWithRoles(RoleName::FACULTY, RoleName::STUDENT))
        ->get('/dashboard')
        ->assertRedirect(route('faculty.dashboard', absolute: false));
});

it('returns forbidden for authenticated users without a recognized role', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertForbidden();
});

it('allows admins to access admin dashboard', function () {
    $this->actingAs(userWithRoles(RoleName::ADMIN))
        ->get('/admin')
        ->assertOk()
        ->assertSee('Dashboard')->assertSee('Recent Courses');
});

it('blocks faculty from admin dashboard', function () {
    $this->actingAs(userWithRoles(RoleName::FACULTY))
        ->get('/admin')
        ->assertForbidden();
});

it('blocks students from admin dashboard', function () {
    $this->actingAs(userWithRoles(RoleName::STUDENT))
        ->get('/admin')
        ->assertForbidden();
});

it('allows faculty to access faculty dashboard', function () {
    $this->actingAs(userWithRoles(RoleName::FACULTY))
        ->get('/faculty')
        ->assertOk()
        ->assertSee('Faculty Dashboard')->assertSee('My Courses');
});

it('blocks students from faculty dashboard', function () {
    $this->actingAs(userWithRoles(RoleName::STUDENT))
        ->get('/faculty')
        ->assertForbidden();
});

it('allows students to access student dashboard', function () {
    $this->actingAs(userWithRoles(RoleName::STUDENT))
        ->get('/student')
        ->assertOk()
        ->assertSee('Your course will become available when your faculty member deploys it.');
});

it('uses permission rules for admin access to student dashboard', function () {
    $this->actingAs(userWithRoles(RoleName::ADMIN))
        ->get('/student')
        ->assertForbidden();
});

it('uses permission rules for faculty access to student dashboard', function () {
    $this->actingAs(userWithRoles(RoleName::FACULTY))
        ->get('/student')
        ->assertForbidden();
});

it('shows role switcher placeholder for users with multiple roles', function () {
    $this->actingAs(userWithRoles(RoleName::ADMIN, RoleName::FACULTY))
        ->get('/admin')
        ->assertOk()
        ->assertSee('Multiple role contexts available.')
        ->assertSee('Role switching will be available in a later phase.');
});

it('does not show role switcher placeholder for users with one role', function () {
    $this->actingAs(userWithRoles(RoleName::ADMIN))
        ->get('/admin')
        ->assertOk()
        ->assertDontSee('Multiple role contexts available.');
});

it('keeps the Breeze login route working', function () {
    $this->get('/login')->assertOk();
});



