<?php

use App\Models\FirmTeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('adds audit safe removal fields to firm team members', function () {
    expect(Schema::hasColumns('firm_team_members', [
        'removed_at',
        'removed_by_faculty_id',
        'removal_reason',
    ]))->toBeTrue();
});

it('persists and casts firm team member removal metadata', function () {
    $faculty = User::factory()->create();
    $removedAt = now()->subMinute();

    $membership = FirmTeamMember::factory()->create([
        'active' => 0,
        'removed_at' => $removedAt,
        'removed_by_faculty_id' => $faculty->id,
        'removal_reason' => 'Student requested reassignment.',
    ]);

    $membership->refresh();

    expect($membership->active)->toBeFalse()
        ->and($membership->removed_at)->not->toBeNull()
        ->and($membership->removed_at->toDateTimeString())->toBe($removedAt->toDateTimeString())
        ->and($membership->removed_by_faculty_id)->toBe($faculty->id)
        ->and($membership->removedByFaculty->is($faculty))->toBeTrue()
        ->and($membership->removal_reason)->toBe('Student requested reassignment.');
});

it('marks a firm team member as removed with optional faculty and reason', function () {
    $faculty = User::factory()->create();
    $membership = FirmTeamMember::factory()->create();

    $membership->markRemoved($faculty, 'Moved to another firm.');

    $membership->refresh();

    expect($membership->active)->toBeFalse()
        ->and($membership->removed_at)->not->toBeNull()
        ->and($membership->removed_by_faculty_id)->toBe($faculty->id)
        ->and($membership->removedByFaculty->is($faculty))->toBeTrue()
        ->and($membership->removal_reason)->toBe('Moved to another firm.');
});

it('keeps the existing firm team member factory compatible', function () {
    $membership = FirmTeamMember::factory()->create();

    expect($membership->exists)->toBeTrue()
        ->and($membership->active)->toBeTrue()
        ->and($membership->removed_at)->toBeNull()
        ->and($membership->removed_by_faculty_id)->toBeNull()
        ->and($membership->removal_reason)->toBeNull();
});
