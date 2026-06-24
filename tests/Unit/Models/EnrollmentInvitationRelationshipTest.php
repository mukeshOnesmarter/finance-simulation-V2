<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('adds a nullable invitation reference to enrollments', function () {
    expect(Schema::hasColumn('enrollments', 'invitation_id'))->toBeTrue();

    $course = Course::factory()->create();
    $invitation = Invitation::factory()->for($course)->create();
    $enrollment = Enrollment::factory()->for($course)->forInvitation($invitation)->create();

    expect($enrollment->refresh()->invitation_id)->toBe($invitation->id);
});

it('relates enrollments and invitations directly', function () {
    $course = Course::factory()->create();
    $invitation = Invitation::factory()->for($course)->create();
    $enrollment = Enrollment::factory()->for($course)->forInvitation($invitation)->create();

    expect($enrollment->invitation->is($invitation))->toBeTrue()
        ->and($invitation->enrollment->is($enrollment))->toBeTrue();
});

it('sets enrollment invitation id to null when an invitation is deleted', function () {
    $course = Course::factory()->create();
    $invitation = Invitation::factory()->for($course)->create();
    $enrollment = Enrollment::factory()->for($course)->forInvitation($invitation)->create();

    $invitation->delete();

    expect($enrollment->refresh()->invitation_id)->toBeNull()
        ->and(Enrollment::query()->whereKey($enrollment->id)->exists())->toBeTrue();
});