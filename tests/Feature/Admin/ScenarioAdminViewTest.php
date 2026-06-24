<?php

use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Admin\Scenarios\ScenarioIndex;
use App\Livewire\Admin\Scenarios\ScenarioShow;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    $this->seed(\Database\Seeders\ProductScenarioSeeder::class);
    $this->seed(\Database\Seeders\CfManufacturingScenarioSeeder::class);
});

function scenarioAdminViewUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function cfManufacturingScenario(): Scenario
{
    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

it('loads the scenario list for admins', function () {
    $this->actingAs(scenarioAdminViewUser(RoleName::ADMIN))
        ->get(route('admin.scenarios.index'))
        ->assertOk()
        ->assertSee('Scenarios');
});

it('shows seeded CF Manufacturing on the scenario list', function () {
    $this->actingAs(scenarioAdminViewUser(RoleName::ADMIN));

    Livewire::test(ScenarioIndex::class)
        ->assertSee('CF')
        ->assertSee(ScenarioCode::MANUFACTURING->value)
        ->assertSee('CF Manufacturing')
        ->assertSee('App\\Services\\Engines\\CorporateFinance\\ManufacturingCFEngine');
});

it('filters scenarios by product', function () {
    $cf = Product::query()->where('code', ProductCode::CF->value)->firstOrFail();
    $scm = Product::query()->where('code', ProductCode::SCM->value)->firstOrFail();

    Scenario::query()->create([
        'product_id' => $scm->id,
        'code' => 'SCM_TEST',
        'name' => 'SCM Test Scenario',
        'version' => '1.0',
        'engine_class_name' => 'App\\Services\\Engines\\SupplyChain\\TestEngine',
        'active' => true,
    ]);

    $this->actingAs(scenarioAdminViewUser(RoleName::ADMIN));

    Livewire::test(ScenarioIndex::class)
        ->set('productFilter', (string) $cf->id)
        ->assertSee('CF Manufacturing')
        ->assertDontSee('SCM Test Scenario')
        ->set('productFilter', (string) $scm->id)
        ->assertSee('SCM Test Scenario')
        ->assertDontSee('CF Manufacturing');
});

it('filters scenarios by active flag', function () {
    $cf = Product::query()->where('code', ProductCode::CF->value)->firstOrFail();

    Scenario::query()->create([
        'product_id' => $cf->id,
        'code' => 'INACTIVE_TEST',
        'name' => 'Inactive Test Scenario',
        'version' => '1.0',
        'engine_class_name' => 'App\\Services\\Engines\\CorporateFinance\\InactiveTestEngine',
        'active' => false,
    ]);

    $this->actingAs(scenarioAdminViewUser(RoleName::ADMIN));

    Livewire::test(ScenarioIndex::class)
        ->set('activeFilter', 'inactive')
        ->assertSee('Inactive Test Scenario')
        ->assertDontSee('CF Manufacturing')
        ->set('activeFilter', 'active')
        ->assertSee('CF Manufacturing')
        ->assertDontSee('Inactive Test Scenario');
});

it('loads the scenario detail page', function () {
    $scenario = cfManufacturingScenario();

    $this->actingAs(scenarioAdminViewUser(RoleName::ADMIN))
        ->get(route('admin.scenarios.show', $scenario))
        ->assertOk()
        ->assertSee('CF Manufacturing')
        ->assertSee('Scenario parameters');
});

it('shows the exact engine class name on scenario detail', function () {
    $this->actingAs(scenarioAdminViewUser(RoleName::ADMIN));

    Livewire::test(ScenarioShow::class, ['scenario' => cfManufacturingScenario()])
        ->assertSee('App\\Services\\Engines\\CorporateFinance\\ManufacturingCFEngine');
});

it('shows scenario parameters with extracted value display', function () {
    $this->actingAs(scenarioAdminViewUser(RoleName::ADMIN));

    Livewire::test(ScenarioShow::class, ['scenario' => cfManufacturingScenario()])
        ->assertSee('p1_base_price')
        ->assertSee('500')
        ->assertSee('Manufacturing CF parameter: P1 Base Price')
        ->assertDontSee('{&quot;value&quot;:500}', false);
});

it('shows decision categories in sort order', function () {
    $this->actingAs(scenarioAdminViewUser(RoleName::ADMIN));

    Livewire::test(ScenarioShow::class, ['scenario' => cfManufacturingScenario()])
        ->assertSeeInOrder([
            'forecasting',
            'sourcing',
            'pricing',
            'production',
            'marketing',
            'quality',
            'logistics',
            'notes_elections',
            'certification',
        ])
        ->assertSee('Version: 1.0')
        ->assertSee('Source: phase_1_placeholder')
        ->assertSee('&quot;version&quot;: &quot;1.0&quot;', false)
        ->assertSee('&quot;source&quot;: &quot;phase_1_placeholder&quot;', false);
});

it('shows an empty state when KPI definitions do not exist', function () {
    $this->actingAs(scenarioAdminViewUser(RoleName::ADMIN));

    Livewire::test(ScenarioShow::class, ['scenario' => cfManufacturingScenario()])
        ->assertSee('No KPI definitions configured for this scenario.');
});

it('does not expose create edit or delete scenario controls', function () {
    $this->actingAs(scenarioAdminViewUser(RoleName::ADMIN));

    Livewire::test(ScenarioIndex::class)
        ->assertDontSee('Create scenario')
        ->assertDontSee('Edit scenario')
        ->assertDontSee('Delete scenario')
        ->assertDontSee('/admin/scenarios/create')
        ->assertDontSee('/edit');

    Livewire::test(ScenarioShow::class, ['scenario' => cfManufacturingScenario()])
        ->assertDontSee('Create scenario')
        ->assertDontSee('Edit scenario')
        ->assertDontSee('Delete scenario')
        ->assertDontSee('/admin/scenarios/create')
        ->assertDontSee('/edit');
});

it('allows super admins to access scenario admin views', function () {
    $scenario = cfManufacturingScenario();

    $this->actingAs(scenarioAdminViewUser(RoleName::SUPER_ADMIN));

    $this->get(route('admin.scenarios.index'))->assertOk();
    $this->get(route('admin.scenarios.show', $scenario))->assertOk();
});
