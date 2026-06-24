<?php

use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    $this->seed(\Database\Seeders\ProductScenarioSeeder::class);
    $this->seed(\Database\Seeders\CfManufacturingScenarioSeeder::class);
});

function productAdminAuthorizationUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('denies faculty access to product admin routes', function () {
    $product = Product::query()->where('code', ProductCode::CF->value)->firstOrFail();

    $this->actingAs(productAdminAuthorizationUser(RoleName::FACULTY));

    $this->get(route('admin.products.index'))->assertForbidden();
    $this->get(route('admin.products.show', $product))->assertForbidden();
});

it('denies student access to product admin routes', function () {
    $product = Product::query()->where('code', ProductCode::CF->value)->firstOrFail();

    $this->actingAs(productAdminAuthorizationUser(RoleName::STUDENT));

    $this->get(route('admin.products.index'))->assertForbidden();
    $this->get(route('admin.products.show', $product))->assertForbidden();
});
