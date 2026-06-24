<?php

use App\Enums\RoleName;
use App\Livewire\Admin\Users\UserCreate;
use App\Livewire\Admin\Users\UserIndex;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
});

function userManagementUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function managedUser(string $name, string $email, RoleName $role, bool $active = false): User
{
    $user = User::factory()->create([
        'name' => $name,
        'email' => $email,
        'email_verified_at' => $active ? now() : null,
    ]);
    $user->assignRole($role->value);

    return $user;
}

it('loads the user list for admins', function () {
    $this->actingAs(userManagementUser(RoleName::ADMIN))
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertSee('Users');
});

it('displays user names emails roles verified status and dates', function () {
    $user = managedUser('Morgan Admin', 'morgan@example.test', RoleName::ADMIN, true);

    $this->actingAs(userManagementUser(RoleName::ADMIN));

    Livewire::test(UserIndex::class)
        ->assertSee('Morgan Admin')
        ->assertSee('morgan@example.test')
        ->assertSee(RoleName::ADMIN->value)
        ->assertSee('Verified')
        ->assertSee($user->email_verified_at->format('Y-m-d'))
        ->assertSee($user->created_at->format('Y-m-d'));
});

it('filters users by role', function (RoleName $role, string $visible, string $hidden) {
    managedUser('Admin Person', 'admin-person@example.test', RoleName::ADMIN);
    managedUser('Faculty Person', 'faculty-person@example.test', RoleName::FACULTY);
    managedUser('Student Person', 'student-person@example.test', RoleName::STUDENT);

    $this->actingAs(userManagementUser(RoleName::ADMIN));

    Livewire::test(UserIndex::class)
        ->set('roleFilter', $role->value)
        ->assertSee($visible)
        ->assertDontSee($hidden);
})->with([
    'admin' => [RoleName::ADMIN, 'Admin Person', 'Faculty Person'],
    'faculty' => [RoleName::FACULTY, 'Faculty Person', 'Student Person'],
    'student' => [RoleName::STUDENT, 'Student Person', 'Admin Person'],
]);

it('filters users by verified status', function () {
    managedUser('Ready User', 'ready@example.test', RoleName::STUDENT, true);
    managedUser('Pending User', 'pending@example.test', RoleName::STUDENT, false);

    $this->actingAs(userManagementUser(RoleName::ADMIN));

    Livewire::test(UserIndex::class)
        ->set('activeFilter', 'active')
        ->assertSee('Ready User')
        ->assertDontSee('Pending User')
        ->set('activeFilter', 'inactive')
        ->assertSee('Pending User')
        ->assertDontSee('Ready User');
});

it('searches users by name', function () {
    managedUser('Searchable Name', 'name-search@example.test', RoleName::FACULTY);
    managedUser('Hidden Name', 'hidden-name@example.test', RoleName::FACULTY);

    $this->actingAs(userManagementUser(RoleName::ADMIN));

    Livewire::test(UserIndex::class)
        ->set('search', 'Searchable')
        ->assertSee('Searchable Name')
        ->assertDontSee('Hidden Name');
});

it('searches users by email', function () {
    managedUser('Email Match', 'match-email@example.test', RoleName::FACULTY);
    managedUser('Email Hidden', 'hidden-email@example.test', RoleName::FACULTY);

    $this->actingAs(userManagementUser(RoleName::ADMIN));

    Livewire::test(UserIndex::class)
        ->set('search', 'match-email@example.test')
        ->assertSee('Email Match')
        ->assertDontSee('Email Hidden');
});

it('hydrates URL query parameters into user list filters', function () {
    $this->actingAs(userManagementUser(RoleName::ADMIN))
        ->get(route('admin.users.index', [
            'roleFilter' => RoleName::FACULTY->value,
            'activeFilter' => 'inactive',
            'search' => 'needle',
        ]))
        ->assertOk()
        ->assertSee('&quot;roleFilter&quot;:&quot;faculty&quot;', false)
        ->assertSee('&quot;activeFilter&quot;:&quot;inactive&quot;', false)
        ->assertSee('&quot;search&quot;:&quot;needle&quot;', false);
});

it('validates user creation input', function () {
    User::factory()->create(['email' => 'taken@example.test']);

    $this->actingAs(userManagementUser(RoleName::ADMIN));

    Livewire::test(UserCreate::class)
        ->set('name', '')
        ->set('email', 'taken@example.test')
        ->set('role', RoleName::SUPER_ADMIN->value)
        ->call('save')
        ->assertHasErrors([
            'name' => 'required',
            'email' => 'unique',
            'role' => 'in',
        ]);
});

it('creates admin faculty and student users with selected roles and unverified emails', function (RoleName $role) {
    $this->actingAs(userManagementUser(RoleName::ADMIN));

    Livewire::test(UserCreate::class)
        ->set('name', 'Created '.$role->value)
        ->set('email', $role->value.'-created@example.test')
        ->set('role', $role->value)
        ->set('active', true)
        ->call('save')
        ->assertRedirect(route('admin.users.index'));

    $user = User::query()->where('email', $role->value.'-created@example.test')->firstOrFail();

    expect($user->name)->toBe('Created '.$role->value)
        ->and($user->hasRole($role->value))->toBeTrue()
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->password)->not->toBe('')
        ->and(Hash::needsRehash($user->password))->toBeFalse();
})->with([
    'admin' => RoleName::ADMIN,
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);

it('does not display generated passwords on create', function () {
    $this->actingAs(userManagementUser(RoleName::ADMIN))
        ->get(route('admin.users.create'))
        ->assertOk()
        ->assertDontSee('Temporary password')
        ->assertDontSee('Admin-set password');
});

it('does not send email when send invite checkbox is selected', function () {
    Mail::fake();

    $this->actingAs(userManagementUser(RoleName::ADMIN));

    Livewire::test(UserCreate::class)
        ->set('name', 'Invite Placeholder')
        ->set('email', 'invite-placeholder@example.test')
        ->set('role', RoleName::FACULTY->value)
        ->set('send_invite_email', true)
        ->call('save');

    Mail::assertNothingSent();
});

