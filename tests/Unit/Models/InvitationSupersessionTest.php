<?php

use App\Models\Course;
use App\Models\Invitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('adds supersession fields to invitations', function () {
    expect(Schema::hasColumns('invitations', [
        'superseded_at',
        'superseded_by_invitation_id',
    ]))->toBeTrue();
});

it('persists supersession timestamps and references the replacing invitation', function () {
    $course = Course::factory()->create();
    $oldInvitation = Invitation::factory()->forCourse($course)->create([
        'email' => 'student@example.com',
    ]);
    $newInvitation = Invitation::factory()->forCourse($course)->create([
        'email' => 'student@example.com',
    ]);

    $oldInvitation->update([
        'superseded_at' => now(),
        'superseded_by_invitation_id' => $newInvitation->id,
    ]);

    expect($oldInvitation->fresh()->superseded_at)->not->toBeNull()
        ->and($oldInvitation->fresh()->superseded_by_invitation_id)->toBe($newInvitation->id);
});

it('relates a superseded invitation to the invitation that replaced it', function () {
    $course = Course::factory()->create();
    $oldInvitation = Invitation::factory()->forCourse($course)->create([
        'email' => 'learner@example.com',
    ]);
    $newInvitation = Invitation::factory()->forCourse($course)->create([
        'email' => 'learner@example.com',
    ]);

    $oldInvitation->update([
        'superseded_at' => now(),
        'superseded_by_invitation_id' => $newInvitation->id,
    ]);

    expect($oldInvitation->fresh()->supersededBy->is($newInvitation))->toBeTrue()
        ->and($newInvitation->fresh()->supersedes->is($oldInvitation))->toBeTrue();
});

it('defines active invitations as unused non superseded and unexpired', function () {
    $course = Course::factory()->create();
    $active = Invitation::factory()->forCourse($course)->create([
        'email' => 'active@example.com',
        'used_at' => null,
        'superseded_at' => null,
        'expires_at' => now()->addDay(),
    ]);
    $used = Invitation::factory()->forCourse($course)->create([
        'email' => 'used@example.com',
        'used_at' => now(),
        'superseded_at' => null,
        'expires_at' => now()->addDay(),
    ]);
    $expired = Invitation::factory()->forCourse($course)->create([
        'email' => 'expired@example.com',
        'used_at' => null,
        'superseded_at' => null,
        'expires_at' => now()->subMinute(),
    ]);
    $newInvitation = Invitation::factory()->forCourse($course)->create([
        'email' => 'superseded@example.com',
    ]);
    $superseded = Invitation::factory()->forCourse($course)->create([
        'email' => 'superseded@example.com',
        'used_at' => null,
        'superseded_at' => now(),
        'superseded_by_invitation_id' => $newInvitation->id,
        'expires_at' => now()->addDay(),
    ]);

    $activeInvitations = Invitation::query()->active()->pluck('id');

    expect($activeInvitations)->toContain($active->id)
        ->and($activeInvitations)->toContain($newInvitation->id)
        ->and($activeInvitations)->not->toContain($used->id)
        ->and($activeInvitations)->not->toContain($expired->id)
        ->and($activeInvitations)->not->toContain($superseded->id);
});

it('keeps the invitation factory compatible with generated tokens and expiration', function () {
    $invitation = Invitation::factory()->create();

    expect($invitation->id)->toBeInt()
        ->and($invitation->token)->toHaveLength(40)
        ->and($invitation->expires_at)->not->toBeNull()
        ->and($invitation->superseded_at)->toBeNull()
        ->and($invitation->superseded_by_invitation_id)->toBeNull();
});


