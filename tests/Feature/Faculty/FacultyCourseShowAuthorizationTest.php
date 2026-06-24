<?php

use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CourseShow;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function facultyCourseShowAuthorizationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyCourseShowAuthorizationCourseFor(User $faculty): Course
{
    $course = Course::factory()->create(['name' => 'Authorization Detail Course']);

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);

    return $course;
}

it('allows assigned faculty users to access course detail', function () {
    $faculty = facultyCourseShowAuthorizationUser(RoleName::FACULTY);
    $course = facultyCourseShowAuthorizationCourseFor($faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $course))
        ->assertOk()
        ->assertSee('Authorization Detail Course');
});

it('denies unassigned faculty users', function () {
    $faculty = facultyCourseShowAuthorizationUser(RoleName::FACULTY);
    $course = Course::factory()->create();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $course))
        ->assertForbidden();
});

it('denies students and admin-only users', function (RoleName $role) {
    $user = facultyCourseShowAuthorizationUser($role);
    $course = Course::factory()->create();

    $this->actingAs($user)
        ->get(route('faculty.courses.show', $course))
        ->assertForbidden();
})->with([
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('allows assigned multi-role admin faculty users', function () {
    $user = facultyCourseShowAuthorizationUser(RoleName::ADMIN, RoleName::FACULTY);
    $course = facultyCourseShowAuthorizationCourseFor($user);

    $this->actingAs($user)
        ->get(route('faculty.courses.show', $course))
        ->assertOk();

    Livewire::actingAs($user)
        ->test(CourseShow::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Authorization Detail Course');
});
