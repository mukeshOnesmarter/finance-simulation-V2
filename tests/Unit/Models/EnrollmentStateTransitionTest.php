<?php

use App\Enums\EnrollmentState;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(Tests\TestCase::class, RefreshDatabase::class);

function latestEnrollmentActivity(): Activity
{
    return Activity::query()->where('log_name', 'enrollment_state')->latest('id')->firstOrFail();
}

it('marks enrollments enrolled assigned and active with activity logs', function () {
    $course = Course::factory()->create();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $enrollment = Enrollment::factory()->for($course)->create(['registered_at' => null, 'assigned_at' => null]);
    $actor = User::factory()->create();

    $enrollment->markEnrolled($actor, 'student registered');
    $activity = latestEnrollmentActivity();

    expect($enrollment->refresh()->state)->toBe(EnrollmentState::ENROLLED)
        ->and($enrollment->registered_at)->not->toBeNull()
        ->and($activity->subject->is($enrollment))->toBeTrue()
        ->and($activity->causer->is($actor))->toBeTrue()
        ->and($activity->properties->get('old_state'))->toBe(EnrollmentState::INVITED->value)
        ->and($activity->properties->get('new_state'))->toBe(EnrollmentState::ENROLLED->value)
        ->and($activity->properties->get('reason'))->toBe('student registered');

    $enrollment->markAssigned($firm);
    expect($enrollment->refresh()->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($enrollment->assigned_to_firm_id)->toBe($firm->id)
        ->and($enrollment->assigned_at)->not->toBeNull();

    $enrollment->markActive();
    expect($enrollment->refresh()->state)->toBe(EnrollmentState::ACTIVE)
        ->and(Activity::where('log_name', 'enrollment_state')->count())->toBe(3);
});

it('rejects assigning an enrollment to a firm from another course', function () {
    $enrollment = Enrollment::factory()->for(Course::factory()->create())->create();
    $otherFirm = Firm::factory()->for(Course::factory()->create())->create(['firm_number' => 1]);

    expect(fn () => $enrollment->markAssigned($otherFirm))->toThrow(\DomainException::class);
});


