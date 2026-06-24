<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Support\ProductContext;

function requestProductContext(object $testCase, string $host): ProductContext
{
    $testCase->get("http://{$host}/")->assertOk();

    return app(ProductContext::class);
}

it('resolves cf.flexee.org as CF product context', function () {
    $context = requestProductContext($this, 'cf.flexee.org');

    expect($context->code)->toBe('CF')
        ->and($context->subdomain)->toBe('cf')
        ->and($context->host)->toBe('cf.flexee.org')
        ->and($context->isCrossProductAdmin)->toBeFalse();
});

it('resolves scm.flexee.org as SCM product context', function () {
    $context = requestProductContext($this, 'scm.flexee.org');

    expect($context->code)->toBe('SCM')
        ->and($context->subdomain)->toBe('scm')
        ->and($context->host)->toBe('scm.flexee.org')
        ->and($context->isCrossProductAdmin)->toBeFalse();
});

it('resolves admin.flexee.org as ADMIN cross product context', function () {
    $context = requestProductContext($this, 'admin.flexee.org');

    expect($context->code)->toBe('ADMIN')
        ->and($context->subdomain)->toBe('admin')
        ->and($context->host)->toBe('admin.flexee.org')
        ->and($context->isCrossProductAdmin)->toBeTrue();
});

it('resolves cf.flexee.test as CF product context', function () {
    $context = requestProductContext($this, 'cf.flexee.test');

    expect($context->code)->toBe('CF')
        ->and($context->subdomain)->toBe('cf')
        ->and($context->host)->toBe('cf.flexee.test')
        ->and($context->isCrossProductAdmin)->toBeFalse();
});

it('resolves scm.flexee.test as SCM product context', function () {
    $context = requestProductContext($this, 'scm.flexee.test');

    expect($context->code)->toBe('SCM')
        ->and($context->subdomain)->toBe('scm')
        ->and($context->host)->toBe('scm.flexee.test')
        ->and($context->isCrossProductAdmin)->toBeFalse();
});

it('resolves admin.flexee.test as ADMIN cross product context', function () {
    $context = requestProductContext($this, 'admin.flexee.test');

    expect($context->code)->toBe('ADMIN')
        ->and($context->subdomain)->toBe('admin')
        ->and($context->host)->toBe('admin.flexee.test')
        ->and($context->isCrossProductAdmin)->toBeTrue();
});

it('returns a controlled 404 for unknown FLEXEE product hosts', function () {
    $this->get('http://unknown.flexee.test/')->assertNotFound();
    $this->get('http://unknown.flexee.org/')->assertNotFound();
});

it('allows non-FLEXEE hosts with a safe null context', function () {
    $this->get('http://localhost/')->assertOk();

    $context = app(ProductContext::class);

    expect($context->isResolved())->toBeFalse()
        ->and($context->code)->toBeNull()
        ->and($context->host)->toBe('localhost');
});

it('keeps the Breeze login route working with product context middleware', function () {
    $this->get('http://cf.flexee.test/login')->assertOk();

    expect(app(ProductContext::class)->code)->toBe('CF');
});

it('keeps dashboard guest redirects working with product context middleware', function () {
    $this->get('http://scm.flexee.test/dashboard')->assertRedirect('/login');

    expect(app(ProductContext::class)->code)->toBe('SCM');
});

it('keeps dashboard redirects working for authenticated users with product context', function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);

    $user = User::factory()->create();
    $user->assignRole(RoleName::STUDENT->value);

    $this->actingAs($user)
        ->get('http://admin.flexee.test/dashboard')
        ->assertRedirect(route('student.dashboard', absolute: false));

    expect(app(ProductContext::class)->code)->toBe('ADMIN')
        ->and(app(ProductContext::class)->isCrossProductAdmin)->toBeTrue();
});
