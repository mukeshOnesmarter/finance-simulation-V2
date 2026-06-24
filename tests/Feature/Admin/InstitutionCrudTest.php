<?php

use App\Enums\RoleName;
use App\Livewire\Admin\Institutions\InstitutionCreate;
use App\Livewire\Admin\Institutions\InstitutionEdit;
use App\Livewire\Admin\Institutions\InstitutionIndex;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
});

function institutionCrudUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('loads the institution list page for admins', function () {
    $institution = Institution::factory()->create(['name' => 'Acme Business School']);

    $this->actingAs(institutionCrudUser(RoleName::ADMIN))
        ->get(route('admin.institutions.index'))
        ->assertOk()
        ->assertSee('Institutions')
        ->assertSee($institution->name);
});

it('paginates institutions', function () {
    Institution::factory()->count(12)->create();

    $this->actingAs(institutionCrudUser(RoleName::ADMIN));

    Livewire::test(InstitutionIndex::class)
        ->assertViewHas('institutions', fn ($institutions) => $institutions->total() === 12 && $institutions->perPage() === 10);
});

it('searches institutions by name and contact email', function () {
    Institution::factory()->create(['name' => 'Acme Finance Institute', 'contact_email' => 'contact@acme.test']);
    Institution::factory()->create(['name' => 'Beta College', 'contact_email' => 'hello@beta.test']);

    $this->actingAs(institutionCrudUser(RoleName::ADMIN));

    Livewire::test(InstitutionIndex::class)
        ->set('search', 'acme')
        ->assertSee('Acme Finance Institute')
        ->assertDontSee('Beta College')
        ->set('search', 'hello@beta.test')
        ->assertSee('Beta College')
        ->assertDontSee('Acme Finance Institute');
});

it('filters institutions by active state', function () {
    Institution::factory()->create(['name' => 'Active University', 'active' => true]);
    Institution::factory()->create(['name' => 'Inactive University', 'active' => false]);

    $this->actingAs(institutionCrudUser(RoleName::ADMIN));

    Livewire::test(InstitutionIndex::class)
        ->set('activeFilter', 'inactive')
        ->assertSee('Inactive University')
        ->assertDontSee('Active University')
        ->set('activeFilter', 'active')
        ->assertSee('Active University')
        ->assertDontSee('Inactive University');
});

it('sorts institutions by approved columns', function () {
    Institution::factory()->create(['name' => 'Alpha Institute', 'active' => true]);
    Institution::factory()->create(['name' => 'Zulu Institute', 'active' => false]);

    $this->actingAs(institutionCrudUser(RoleName::ADMIN));

    Livewire::test(InstitutionIndex::class)
        ->call('sortBy', 'name')
        ->assertViewHas('institutions', function ($institutions) {
            return $institutions->getCollection()->pluck('name')->take(2)->values()->all() === [
                'Zulu Institute',
                'Alpha Institute',
            ];
        })
        ->call('sortBy', 'active')
        ->assertViewHas('institutions', fn ($institutions) => $institutions->getCollection()->first()->active === false);
});

it('creates institutions', function () {
    $admin = institutionCrudUser(RoleName::ADMIN);
    $this->actingAs($admin);

    Livewire::test(InstitutionCreate::class)
        ->set('name', 'New Institution')
        ->set('contact_email', 'admin@new-institution.test')
        ->set('billing_address', '123 Finance Way')
        ->set('billing_contact_name', 'Morgan Admin')
        ->set('timezone', 'America/New_York')
        ->set('default_currency', 'usd')
        ->set('active', true)
        ->call('save')
        ->assertRedirect(route('admin.institutions.index'));

    $institution = Institution::query()->where('name', 'New Institution')->firstOrFail();

    expect($institution->default_currency)->toBe('USD')
        ->and($institution->active)->toBeTrue();

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'institution',
        'description' => 'created',
        'subject_type' => Institution::class,
        'subject_id' => $institution->id,
        'causer_type' => User::class,
        'causer_id' => $admin->id,
    ]);
});

it('edits institutions', function () {
    $admin = institutionCrudUser(RoleName::ADMIN);
    $institution = Institution::factory()->create(['name' => 'Old Institution']);

    $this->actingAs($admin);

    Livewire::test(InstitutionEdit::class, ['institution' => $institution])
        ->set('name', 'Updated Institution')
        ->set('contact_email', 'updated@example.test')
        ->set('default_currency', 'cad')
        ->call('save')
        ->assertRedirect(route('admin.institutions.index'));

    $institution->refresh();

    expect($institution->name)->toBe('Updated Institution')
        ->and($institution->contact_email)->toBe('updated@example.test')
        ->and($institution->default_currency)->toBe('CAD');

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'institution',
        'description' => 'updated',
        'subject_type' => Institution::class,
        'subject_id' => $institution->id,
        'causer_type' => User::class,
        'causer_id' => $admin->id,
    ]);
});

it('validates institution form input', function () {
    $this->actingAs(institutionCrudUser(RoleName::ADMIN));

    Livewire::test(InstitutionCreate::class)
        ->set('name', '')
        ->set('contact_email', 'not-an-email')
        ->set('default_currency', 'US')
        ->call('save')
        ->assertHasErrors([
            'name' => 'required',
            'contact_email' => 'email',
            'default_currency' => 'size',
        ]);
});

it('activates and deactivates institutions without deleting them', function () {
    $admin = institutionCrudUser(RoleName::ADMIN);
    $institution = Institution::factory()->create(['active' => true]);

    $this->actingAs($admin);

    Livewire::test(InstitutionIndex::class)
        ->call('deactivate', $institution->id);

    $institution->refresh();
    expect($institution->active)->toBeFalse();

    $this->assertDatabaseHas('institutions', ['id' => $institution->id]);
    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'institution',
        'description' => 'deactivated',
        'subject_type' => Institution::class,
        'subject_id' => $institution->id,
        'causer_type' => User::class,
        'causer_id' => $admin->id,
    ]);

    Livewire::test(InstitutionIndex::class)
        ->call('activate', $institution->id);

    $institution->refresh();
    expect($institution->active)->toBeTrue();

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'institution',
        'description' => 'activated',
        'subject_type' => Institution::class,
        'subject_id' => $institution->id,
        'causer_type' => User::class,
        'causer_id' => $admin->id,
    ]);
});

it('denies institution admin pages to faculty and students', function (RoleName $role) {
    $institution = Institution::factory()->create();

    $this->actingAs(institutionCrudUser($role));

    $this->get(route('admin.institutions.index'))->assertForbidden();
    $this->get(route('admin.institutions.create'))->assertForbidden();
    $this->get(route('admin.institutions.edit', $institution))->assertForbidden();
})->with([
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);

it('shows the admin role switcher placeholder for multi-role admins', function () {
    $user = institutionCrudUser(RoleName::ADMIN);
    $user->assignRole(RoleName::FACULTY->value);

    $this->actingAs($user)
        ->get(route('admin.institutions.index'))
        ->assertOk()
        ->assertSee('Multiple role contexts available.')
        ->assertSee('Role switching will be available in a later phase.');
});
