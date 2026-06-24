<?php

use App\Enums\RoleName;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function policyUserWithRoleForFirmPolicy(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function assignFacultyToCourseForFirmPolicy(User $faculty, Course $course): void
{
    CourseFaculty::create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'co',
        'added_at' => now(),
    ]);
}

it('allows super admins to view and manage any firm', function () {
    $firm = Firm::factory()->create();
    $superAdmin = policyUserWithRoleForFirmPolicy(RoleName::SUPER_ADMIN);

    expect($superAdmin->can('view', $firm))->toBeTrue()
        ->and($superAdmin->can('manage', $firm))->toBeTrue()
        ->and($superAdmin->can('update', $firm))->toBeTrue()
        ->and($superAdmin->can('delete', $firm))->toBeTrue();
});

it('allows admins with course management permission to view and manage firms', function () {
    $firm = Firm::factory()->create();
    $admin = policyUserWithRoleForFirmPolicy(RoleName::ADMIN);

    expect($admin->can('view', $firm))->toBeTrue()
        ->and($admin->can('manage', $firm))->toBeTrue()
        ->and($admin->can('update', $firm))->toBeTrue()
        ->and($admin->can('delete', $firm))->toBeTrue();
});

it('allows assigned faculty to view and manage firms in their course', function () {
    $course = Course::factory()->create();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $faculty = policyUserWithRoleForFirmPolicy(RoleName::FACULTY);

    assignFacultyToCourseForFirmPolicy($faculty, $course);

    expect($faculty->can('view', $firm))->toBeTrue()
        ->and($faculty->can('manage', $firm))->toBeTrue()
        ->and($faculty->can('update', $firm))->toBeTrue()
        ->and($faculty->can('delete', $firm))->toBeTrue();
});

it('blocks faculty assigned to a different course from viewing or managing the firm', function () {
    $course = Course::factory()->create();
    $otherCourse = Course::factory()->create();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $faculty = policyUserWithRoleForFirmPolicy(RoleName::FACULTY);

    assignFacultyToCourseForFirmPolicy($faculty, $otherCourse);

    expect($faculty->can('view', $firm))->toBeFalse()
        ->and($faculty->can('manage', $firm))->toBeFalse();
});

it('allows active student firm members to view only their own firm', function () {
    $course = Course::factory()->create();
    $ownFirm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $otherFirm = Firm::factory()->for($course)->create(['firm_number' => 2]);
    $student = policyUserWithRoleForFirmPolicy(RoleName::STUDENT);

    FirmTeamMember::factory()->for($ownFirm)->for($student)->create(['active' => true]);

    expect($student->can('view', $ownFirm))->toBeTrue()
        ->and($student->can('view', $otherFirm))->toBeFalse()
        ->and($student->can('manage', $ownFirm))->toBeFalse();
});

it('blocks students who are not active firm members', function () {
    $firm = Firm::factory()->create();
    $nonMember = policyUserWithRoleForFirmPolicy(RoleName::STUDENT);
    $inactiveMember = policyUserWithRoleForFirmPolicy(RoleName::STUDENT);

    FirmTeamMember::factory()->for($firm)->for($inactiveMember)->create(['active' => false]);

    expect($nonMember->can('view', $firm))->toBeFalse()
        ->and($inactiveMember->can('view', $firm))->toBeFalse();
});
