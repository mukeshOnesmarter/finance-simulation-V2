<?php

use App\Enums\RoleName;
use App\Models\Course;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function courseShowAuthorizationUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('allows admins and super admins to access course detail', function (RoleName $role) {
    $course = Course::factory()->create();

    $this->actingAs(courseShowAuthorizationUser($role))
        ->get(route('admin.courses.show', $course))
        ->assertOk();
})->with([
    'admin' => RoleName::ADMIN,
    'super admin' => RoleName::SUPER_ADMIN,
]);

it('denies faculty access to course detail', function () {
    $course = Course::factory()->create();

    $this->actingAs(courseShowAuthorizationUser(RoleName::FACULTY))
        ->get(route('admin.courses.show', $course))
        ->assertForbidden();
});

it('denies student access to course detail', function () {
    $course = Course::factory()->create();

    $this->actingAs(courseShowAuthorizationUser(RoleName::STUDENT))
        ->get(route('admin.courses.show', $course))
        ->assertForbidden();
});
