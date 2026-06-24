<?php

use App\Enums\RoleName;
use App\Models\Scenario;
use App\Models\User;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    $this->seed(\Database\Seeders\ProductScenarioSeeder::class);
    $this->seed(\Database\Seeders\CfManufacturingScenarioSeeder::class);
});

function scenarioAdminAuthorizationUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('denies faculty access to scenario admin routes', function () {
    $scenario = Scenario::query()->firstOrFail();

    $this->actingAs(scenarioAdminAuthorizationUser(RoleName::FACULTY));

    $this->get(route('admin.scenarios.index'))->assertForbidden();
    $this->get(route('admin.scenarios.show', $scenario))->assertForbidden();
});

it('denies student access to scenario admin routes', function () {
    $scenario = Scenario::query()->firstOrFail();

    $this->actingAs(scenarioAdminAuthorizationUser(RoleName::STUDENT));

    $this->get(route('admin.scenarios.index'))->assertForbidden();
    $this->get(route('admin.scenarios.show', $scenario))->assertForbidden();
});
