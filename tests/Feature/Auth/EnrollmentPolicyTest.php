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

function policyUserWithRoleForEnrollmentPolicy(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function assignFacultyToCourseForEnrollmentPolicy(User $faculty, Course $course): void
{
    CourseFaculty::create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'co',
        'added_at' => now(),
    ]);
}

it('allows super admins to view and manage any enrollment', function () {
    $enrollment = Enrollment::factory()->create();
    $superAdmin = policyUserWithRoleForEnrollmentPolicy(RoleName::SUPER_ADMIN);

    expect($superAdmin->can('view', $enrollment))->toBeTrue()
        ->and($superAdmin->can('manage', $enrollment))->toBeTrue()
        ->and($superAdmin->can('update', $enrollment))->toBeTrue()
        ->and($superAdmin->can('delete', $enrollment))->toBeTrue();
});

it('allows admins with course management permission to view and manage enrollments', function () {
    $enrollment = Enrollment::factory()->create();
    $admin = policyUserWithRoleForEnrollmentPolicy(RoleName::ADMIN);

    expect($admin->can('view', $enrollment))->toBeTrue()
        ->and($admin->can('manage', $enrollment))->toBeTrue()
        ->and($admin->can('update', $enrollment))->toBeTrue()
        ->and($admin->can('delete', $enrollment))->toBeTrue();
});

it('allows faculty assigned to the course to view and manage enrollment', function () {
    $course = Course::factory()->create();
    $enrollment = Enrollment::factory()->for($course)->create();
    $faculty = policyUserWithRoleForEnrollmentPolicy(RoleName::FACULTY);

    assignFacultyToCourseForEnrollmentPolicy($faculty, $course);

    expect($faculty->can('view', $enrollment))->toBeTrue()
        ->and($faculty->can('manage', $enrollment))->toBeTrue()
        ->and($faculty->can('update', $enrollment))->toBeTrue()
        ->and($faculty->can('delete', $enrollment))->toBeTrue();
});

it('blocks faculty assigned to another course from viewing or managing enrollment', function () {
    $course = Course::factory()->create();
    $otherCourse = Course::factory()->create();
    $enrollment = Enrollment::factory()->for($course)->create();
    $faculty = policyUserWithRoleForEnrollmentPolicy(RoleName::FACULTY);

    assignFacultyToCourseForEnrollmentPolicy($faculty, $otherCourse);

    expect($faculty->can('view', $enrollment))->toBeFalse()
        ->and($faculty->can('manage', $enrollment))->toBeFalse();
});

it('allows students to view their own enrollment only', function () {
    $student = policyUserWithRoleForEnrollmentPolicy(RoleName::STUDENT);
    $otherStudent = policyUserWithRoleForEnrollmentPolicy(RoleName::STUDENT);
    $ownEnrollment = Enrollment::factory()->for($student)->create();
    $otherEnrollment = Enrollment::factory()->for($otherStudent)->create();

    expect($student->can('view', $ownEnrollment))->toBeTrue()
        ->and($student->can('view', $otherEnrollment))->toBeFalse()
        ->and($student->can('manage', $ownEnrollment))->toBeFalse();
});

it('blocks unrelated users from viewing enrollment', function () {
    $enrollment = Enrollment::factory()->create();
    $unrelatedUser = User::factory()->create();

    expect($unrelatedUser->can('view', $enrollment))->toBeFalse();
});
