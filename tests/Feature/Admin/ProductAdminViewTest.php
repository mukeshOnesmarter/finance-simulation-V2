<?php

use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Admin\Products\ProductIndex;
use App\Livewire\Admin\Products\ProductShow;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    $this->seed(\Database\Seeders\ProductScenarioSeeder::class);
    $this->seed(\Database\Seeders\CfManufacturingScenarioSeeder::class);
});

function productAdminViewUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('loads the product list for admins', function () {
    $this->actingAs(productAdminViewUser(RoleName::ADMIN))
        ->get(route('admin.products.index'))
        ->assertOk()
        ->assertSee('Products');
});

it('shows seeded CF and SCM products on the list', function () {
    $this->actingAs(productAdminViewUser(RoleName::ADMIN));

    Livewire::test(ProductIndex::class)
        ->assertSee('CF')
        ->assertSee('Corporate Finance')
        ->assertSee('SCM')
        ->assertSee('Supply Chain Management');
});

it('shows scenario counts on the product list', function () {
    $this->actingAs(productAdminViewUser(RoleName::ADMIN));

    Livewire::test(ProductIndex::class)
        ->assertViewHas('products', function ($products) {
            $cf = $products->firstWhere('code', ProductCode::CF->value);
            $scm = $products->firstWhere('code', ProductCode::SCM->value);

            return $cf?->scenarios_count === 1 && $scm?->scenarios_count === 0;
        })
        ->assertSee('1')
        ->assertSee('0');
});

it('loads the product detail page', function () {
    $product = Product::query()->where('code', ProductCode::CF->value)->firstOrFail();

    $this->actingAs(productAdminViewUser(RoleName::ADMIN))
        ->get(route('admin.products.show', $product))
        ->assertOk()
        ->assertSee('Corporate Finance')
        ->assertSee('cf');
});

it('shows scenarios on product detail', function () {
    $product = Product::query()->where('code', ProductCode::CF->value)->firstOrFail();

    $this->actingAs(productAdminViewUser(RoleName::ADMIN));

    Livewire::test(ProductShow::class, ['product' => $product])
        ->assertSee(ScenarioCode::MANUFACTURING->value)
        ->assertSee('CF Manufacturing')
        ->assertSee('1.0');
});

it('shows the canonical engine class name for CF Manufacturing', function () {
    $product = Product::query()->where('code', ProductCode::CF->value)->firstOrFail();

    $this->actingAs(productAdminViewUser(RoleName::ADMIN));

    Livewire::test(ProductShow::class, ['product' => $product])
        ->assertSee('App\\Services\\Engines\\CorporateFinance\\ManufacturingCFEngine');
});

it('does not expose create edit or delete product controls', function () {
    $product = Product::query()->where('code', ProductCode::CF->value)->firstOrFail();

    $this->actingAs(productAdminViewUser(RoleName::ADMIN));

    Livewire::test(ProductIndex::class)
        ->assertDontSee('Create product')
        ->assertDontSee('Edit product')
        ->assertDontSee('Delete product')
        ->assertDontSee('/admin/products/create')
        ->assertDontSee('/edit');

    Livewire::test(ProductShow::class, ['product' => $product])
        ->assertDontSee('Create product')
        ->assertDontSee('Edit product')
        ->assertDontSee('Delete product')
        ->assertDontSee('/admin/products/create')
        ->assertDontSee('/edit');
});

it('allows super admins to access product admin views', function () {
    $product = Product::query()->where('code', ProductCode::CF->value)->firstOrFail();

    $this->actingAs(productAdminViewUser(RoleName::SUPER_ADMIN));

    $this->get(route('admin.products.index'))->assertOk();
    $this->get(route('admin.products.show', $product))->assertOk();
});
