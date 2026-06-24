<?php

use App\Enums\EnrollmentState;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('creates the enrollment and invitation schema', function () {
    expect(Schema::hasTable('enrollments'))->toBeTrue()
        ->and(Schema::hasColumns('enrollments', [
            'id',
            'course_id',
            'user_id',
            'state',
            'invited_at',
            'invited_by_faculty_id',
            'registered_at',
            'assigned_to_firm_id',
            'assigned_at',
            'paid_at',
            'payment_amount',
            'created_at',
            'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasTable('invitations'))->toBeTrue()
        ->and(Schema::hasColumns('invitations', [
            'id',
            'course_id',
            'email',
            'token',
            'expires_at',
            'used_at',
            'sent_at',
            'sent_by_faculty_id',
            'created_at',
            'updated_at',
        ]))->toBeTrue();
});

it('creates enrollments with uuid ids and invited default state', function () {
    $enrollment = Enrollment::factory()->create(['state' => null]);

    expect(Str::isUuid($enrollment->id))->toBeTrue()
        ->and($enrollment->refresh()->state)->toBe(EnrollmentState::INVITED);
});

it('relates enrollments to courses users and assigned firms', function () {
    $course = Course::factory()->create();
    $user = User::factory()->create();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);

    $enrollment = Enrollment::factory()->for($course)->for($user)->create([
        'assigned_to_firm_id' => $firm->id,
    ]);

    expect($enrollment->course->is($course))->toBeTrue()
        ->and($enrollment->user->is($user))->toBeTrue()
        ->and($enrollment->assignedFirm->is($firm))->toBeTrue()
        ->and($course->enrollments()->first()->is($enrollment))->toBeTrue()
        ->and($user->enrollments()->first()->is($enrollment))->toBeTrue()
        ->and($firm->assignedEnrollments()->first()->is($enrollment))->toBeTrue();
});

it('allows enrollments without users or assigned firms', function () {
    $enrollment = Enrollment::factory()->create([
        'user_id' => null,
        'assigned_to_firm_id' => null,
    ]);

    expect($enrollment->user)->toBeNull()
        ->and($enrollment->assignedFirm)->toBeNull();
});

it('cascades enrollments when a course is deleted', function () {
    $course = Course::factory()->create();
    $enrollment = Enrollment::factory()->for($course)->create();

    $course->delete();

    $this->assertDatabaseMissing('enrollments', [
        'id' => $enrollment->id,
    ]);
});

it('sets enrollment user to null when the user is deleted', function () {
    $user = User::factory()->create();
    $enrollment = Enrollment::factory()->for($user)->create();

    $user->delete();

    expect($enrollment->refresh()->user_id)->toBeNull();
});

it('sets invited by faculty to null when the inviting user is deleted', function () {
    $faculty = User::factory()->create();
    $enrollment = Enrollment::factory()->create([
        'invited_by_faculty_id' => $faculty->id,
    ]);

    $faculty->delete();

    expect($enrollment->refresh()->invited_by_faculty_id)->toBeNull();
});

it('sets assigned firm to null when the assigned firm is deleted', function () {
    $course = Course::factory()->create();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $enrollment = Enrollment::factory()->for($course)->create([
        'assigned_to_firm_id' => $firm->id,
    ]);

    $firm->delete();

    expect($enrollment->refresh()->assigned_to_firm_id)->toBeNull();
});

it('creates invitations with auto increment ids generated tokens and default expiration', function () {
    $before = now()->addDays(7)->subMinute();
    $invitation = Invitation::factory()->create([
        'token' => null,
        'expires_at' => null,
    ]);
    $after = now()->addDays(7)->addMinute();

    expect($invitation->id)->toBeInt()
        ->and($invitation->id)->toBeGreaterThan(0)
        ->and($invitation->token)->toHaveLength(40)
        ->and($invitation->expires_at->between($before, $after))->toBeTrue();
});

it('relates invitations to courses and optional sent by faculty users', function () {
    $course = Course::factory()->create();
    $faculty = User::factory()->create();

    $invitation = Invitation::factory()->for($course)->create([
        'sent_by_faculty_id' => $faculty->id,
    ]);

    expect($invitation->course->is($course))->toBeTrue()
        ->and($invitation->sentByFaculty->is($faculty))->toBeTrue()
        ->and($course->invitations()->first()->is($invitation))->toBeTrue()
        ->and($faculty->sentInvitations()->first()->is($invitation))->toBeTrue();
});

it('cascades invitations when a course is deleted', function () {
    $course = Course::factory()->create();
    $invitation = Invitation::factory()->for($course)->create();

    $course->delete();

    $this->assertDatabaseMissing('invitations', [
        'id' => $invitation->id,
    ]);
});

it('sets sent by faculty to null when the sending user is deleted', function () {
    $faculty = User::factory()->create();
    $invitation = Invitation::factory()->create([
        'sent_by_faculty_id' => $faculty->id,
    ]);

    $faculty->delete();

    expect($invitation->refresh()->sent_by_faculty_id)->toBeNull();
});

it('enforces invitation token uniqueness', function () {
    $token = Str::random(40);

    Invitation::factory()->create(['token' => $token]);

    expect(fn () => Invitation::factory()->create(['token' => $token]))
        ->toThrow(QueryException::class);
});

it('does not enforce unique invitation emails per course', function () {
    $course = Course::factory()->create();
    $email = 'student@example.test';

    Invitation::factory()->for($course)->create(['email' => $email]);
    Invitation::factory()->for($course)->create(['email' => $email]);

    expect(Invitation::where('course_id', $course->id)->where('email', $email)->count())->toBe(2);
});
