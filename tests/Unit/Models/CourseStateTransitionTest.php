<?php

use App\Enums\CourseState;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(Tests\TestCase::class, RefreshDatabase::class);

function latestCourseActivity(): Activity
{
    return Activity::query()->where('log_name', 'course_state')->latest('id')->firstOrFail();
}

it('advances course state in sequence and logs each transition', function () {
    $course = Course::factory()->create();
    $actor = User::factory()->create();

    $course->advanceToQuartersConfigured($actor, 'quarters ready');

    $activity = latestCourseActivity();

    expect($course->refresh()->state)->toBe(CourseState::QUARTERS_CONFIGURED)
        ->and($activity->subject->is($course))->toBeTrue()
        ->and($activity->subject_type)->toBe(Course::class)
        ->and($activity->subject_id)->toBe($course->id)
        ->and($activity->causer->is($actor))->toBeTrue()
        ->and($activity->causer_type)->toBe(User::class)
        ->and($activity->causer_id)->toBe($actor->id)
        ->and($activity->properties->get('old_state'))->toBe(CourseState::CREATED->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseState::QUARTERS_CONFIGURED->value)
        ->and($activity->properties->get('reason'))->toBe('quarters ready');

    $course->advanceToDecisionsConfigured()
        ->advanceToDemandGenerated()
        ->advanceToFacultyAssigned()
        ->advanceToDeployedToFaculty()
        ->advanceToFacultyStudentsInvited()
        ->advanceToFacultyGroupsFormed()
        ->advanceToDeployedToStudents()
        ->advanceToActive()
        ->advanceToCompleted();

    expect($course->refresh()->state)->toBe(CourseState::COMPLETED)
        ->and(Activity::where('log_name', 'course_state')->count())->toBe(10);
});

it('throws for out of order course transitions', function () {
    $course = Course::factory()->create();

    expect(fn () => $course->advanceToDemandGenerated())->toThrow(\DomainException::class);
});

it('treats repeated course transitions to the current target as noops without logging', function () {
    $course = Course::factory()->create();

    $course->advanceToQuartersConfigured();
    $course->advanceToQuartersConfigured();

    expect($course->refresh()->state)->toBe(CourseState::QUARTERS_CONFIGURED)
        ->and(Activity::where('log_name', 'course_state')->count())->toBe(1);
});
