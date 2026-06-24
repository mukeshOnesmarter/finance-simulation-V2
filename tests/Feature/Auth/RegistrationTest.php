<?php

use Illuminate\Support\Facades\Route;

it('disables public registration by default', function () {
    expect(config('auth.registration_enabled'))->toBeFalse()
        ->and(Route::has('register'))->toBeFalse();
});

it('does not render the public registration screen when disabled', function () {
    $this->get('/register')->assertNotFound();
});

it('does not create users through public registration when disabled', function () {
    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
    $this->assertDatabaseMissing('users', [
        'email' => 'test@example.com',
    ]);
});
