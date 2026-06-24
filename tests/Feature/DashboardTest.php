<?php

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Str;

it('creates users with uuid primary keys', function () {
    $user = User::factory()->create();

    expect($user->getKeyType())->toBe('string')
        ->and($user->getIncrementing())->toBeFalse()
        ->and(Str::isUuid($user->id))->toBeTrue();
});

it('redirects guests away from the dashboard', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('returns forbidden for authenticated users without a recognized dashboard role', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertForbidden();
});

it('redirects authenticated students to the student dashboard', function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);

    $user = User::factory()->create();
    $user->assignRole(RoleName::STUDENT->value);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertRedirect(route('student.dashboard', absolute: false));
});
