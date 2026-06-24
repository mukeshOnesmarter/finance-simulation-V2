<?php

use App\Enums\RoleName;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Enrollment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function policyUserWithRoleForCoursePolicy(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function assignFacultyToCourseForCoursePolicy(User $faculty, Course $course): void
{
    CourseFaculty::create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'co',
        'added_at' => now(),
    ]);
}

it('allows super admins to view and manage any course', function () {
    $course = Course::factory()->create();
    $superAdmin = policyUserWithRoleForCoursePolicy(RoleName::SUPER_ADMIN);

    expect($superAdmin->can('view', $course))->toBeTrue()
        ->and($superAdmin->can('manage', $course))->toBeTrue()
        ->and($superAdmin->can('update', $course))->toBeTrue()
        ->and($superAdmin->can('delete', $course))->toBeTrue();
});

it('allows admins with course management permission to view and manage courses', function () {
    $course = Course::factory()->create();
    $admin = policyUserWithRoleForCoursePolicy(RoleName::ADMIN);

    expect($admin->can('view', $course))->toBeTrue()
        ->and($admin->can('manage', $course))->toBeTrue()
        ->and($admin->can('update', $course))->toBeTrue()
        ->and($admin->can('delete', $course))->toBeTrue();
});

it('allows assigned faculty to view a course and blocks unassigned faculty', function () {
    $course = Course::factory()->create();
    $assignedFaculty = policyUserWithRoleForCoursePolicy(RoleName::FACULTY);
    $unassignedFaculty = policyUserWithRoleForCoursePolicy(RoleName::FACULTY);

    assignFacultyToCourseForCoursePolicy($assignedFaculty, $course);

    expect($assignedFaculty->can('view', $course))->toBeTrue()
        ->and($unassignedFaculty->can('view', $course))->toBeFalse();
});

it('allows enrolled students to view a course and blocks students outside the course', function () {
    $course = Course::factory()->create();
    $enrolledStudent = policyUserWithRoleForCoursePolicy(RoleName::STUDENT);
    $outsideStudent = policyUserWithRoleForCoursePolicy(RoleName::STUDENT);

    Enrollment::factory()->for($course)->for($enrolledStudent)->create();

    expect($enrolledStudent->can('view', $course))->toBeTrue()
        ->and($outsideStudent->can('view', $course))->toBeFalse();
});

it('blocks unrelated users and does not allow students to manage courses', function () {
    $course = Course::factory()->create();
    $unrelatedUser = User::factory()->create();
    $student = policyUserWithRoleForCoursePolicy(RoleName::STUDENT);

    Enrollment::factory()->for($course)->for($student)->create();

    expect($unrelatedUser->can('view', $course))->toBeFalse()
        ->and($student->can('manage', $course))->toBeFalse()
        ->and($student->can('update', $course))->toBeFalse()
        ->and($student->can('delete', $course))->toBeFalse();
});
