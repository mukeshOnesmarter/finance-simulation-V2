<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
});

it('defines the approved role names', function () {
    expect(array_column(RoleName::cases(), 'value'))->toBe([
        'super_admin',
        'admin',
        'faculty',
        'student',
    ]);
});

it('defines the approved permission names', function () {
    expect(array_column(PermissionName::cases(), 'value'))->toBe([
        'platform.manage',
        'institutions.manage',
        'products.manage',
        'scenarios.manage',
        'courses.create',
        'courses.manage',
        'courses.deploy_to_faculty',
        'audit.view',
        'faculty_courses.view',
        'faculty_courses.view_firms',
        'faculty_courses.manage_students',
        'faculty_courses.manage_firms',
        'faculty_courses.deploy_to_students',
        'faculty_courses.mimic_firm',
        'faculty_courses.close_quarter',
        'faculty_courses.release_quarter',
        'student_course.view',
        'student_decisions.edit',
        'student_statements.view',
        'certifications.sign',
        'certifications.override',
        'admin.override_certification',
    ]);
});

it('seeds roles and permissions idempotently', function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);

    expect(Role::count())->toBe(count(RoleName::cases()))
        ->and(Permission::count())->toBe(count(PermissionName::cases()))
        ->and(Role::pluck('name')->sort()->values()->all())->toBe(
            collect(RoleName::cases())->map->value->sort()->values()->all(),
        )
        ->and(Permission::pluck('name')->sort()->values()->all())->toBe(
            collect(PermissionName::cases())->map->value->sort()->values()->all(),
        );
});

it('assigns every permission to super admin', function () {
    $role = Role::findByName(RoleName::SUPER_ADMIN->value);

    expect($role->permissions()->pluck('name')->sort()->values()->all())->toBe(
        collect(PermissionName::cases())->map->value->sort()->values()->all(),
    );
});

it('assigns platform permissions and admin certification override to admin', function () {
    $role = Role::findByName(RoleName::ADMIN->value);

    expect($role->hasPermissionTo(PermissionName::COURSES_MANAGE->value))->toBeTrue()
        ->and($role->hasPermissionTo(PermissionName::ADMIN_OVERRIDE_CERTIFICATION->value))->toBeTrue()
        ->and($role->hasPermissionTo(PermissionName::FACULTY_COURSES_VIEW->value))->toBeFalse()
        ->and($role->hasPermissionTo(PermissionName::CERTIFICATIONS_SIGN->value))->toBeFalse();
});

it('assigns faculty permissions and certification override to faculty', function () {
    $role = Role::findByName(RoleName::FACULTY->value);

    foreach (PermissionName::faculty() as $permissionName) {
        expect($role->hasPermissionTo($permissionName->value))->toBeTrue();
    }

    expect($role->hasPermissionTo(PermissionName::CERTIFICATIONS_OVERRIDE->value))->toBeTrue()
        ->and($role->hasPermissionTo(PermissionName::ADMIN_OVERRIDE_CERTIFICATION->value))->toBeFalse();
});

it('assigns student permissions and certification signing to student', function () {
    $role = Role::findByName(RoleName::STUDENT->value);

    foreach (PermissionName::student() as $permissionName) {
        expect($role->hasPermissionTo($permissionName->value))->toBeTrue();
    }

    expect($role->hasPermissionTo(PermissionName::CERTIFICATIONS_SIGN->value))->toBeTrue()
        ->and($role->hasPermissionTo(PermissionName::CERTIFICATIONS_OVERRIDE->value))->toBeFalse()
        ->and($role->hasPermissionTo(PermissionName::ADMIN_OVERRIDE_CERTIFICATION->value))->toBeFalse();
});

it('assigns roles to uuid keyed users', function () {
    $user = User::factory()->create();

    $user->assignRole(RoleName::ADMIN->value);

    expect(Str::isUuid($user->id))->toBeTrue()
        ->and($user->hasRole(RoleName::ADMIN->value))->toBeTrue()
        ->and($user->can(PermissionName::COURSES_MANAGE->value))->toBeTrue()
        ->and($user->can(PermissionName::ADMIN_OVERRIDE_CERTIFICATION->value))->toBeTrue();

    $this->assertDatabaseHas('model_has_roles', [
        'model_id' => $user->id,
        'model_type' => User::class,
    ]);
});
