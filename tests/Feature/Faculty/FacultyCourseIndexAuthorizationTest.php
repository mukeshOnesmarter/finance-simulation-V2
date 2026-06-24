<?php

use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CourseIndex;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function facultyCourseIndexAuthorizationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

it('allows faculty users to access the course list', function () {
    $this->actingAs(facultyCourseIndexAuthorizationUser(RoleName::FACULTY))
        ->get(route('faculty.courses.index'))
        ->assertOk()
        ->assertSee('My Courses');
});

it('denies students from the course list', function () {
    $this->actingAs(facultyCourseIndexAuthorizationUser(RoleName::STUDENT))
        ->get(route('faculty.courses.index'))
        ->assertForbidden();
});

it('denies admin only users from the course list', function () {
    $this->actingAs(facultyCourseIndexAuthorizationUser(RoleName::ADMIN))
        ->get(route('faculty.courses.index'))
        ->assertForbidden();
});

it('allows multi-role users with faculty permission to access the course list', function () {
    $user = facultyCourseIndexAuthorizationUser(RoleName::ADMIN, RoleName::FACULTY);

    $this->actingAs($user)
        ->get(route('faculty.courses.index'))
        ->assertOk()
        ->assertSee('My Courses');

    Livewire::actingAs($user)
        ->test(CourseIndex::class)
        ->assertOk()
        ->assertSee('State')
        ->assertSee('Faculty role');
});

