<?php

use App\Enums\CourseState;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('advances a deployed to students course to active and logs activity', function () {
    $course = Course::factory()->create(['state' => CourseState::DEPLOYED_TO_STUDENTS]);
    $actor = User::factory()->create();

    $course->advanceToActive($actor, 'First quarter opened');

    $activity = Activity::query()
        ->where('log_name', 'course_state')
        ->where('subject_type', Course::class)
        ->where('subject_id', $course->id)
        ->latest('id')
        ->firstOrFail();

    expect($course->refresh()->state)->toBe(CourseState::ACTIVE)
        ->and($activity->causer->is($actor))->toBeTrue()
        ->and($activity->properties->get('old_state'))->toBe(CourseState::DEPLOYED_TO_STUDENTS->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseState::ACTIVE->value)
        ->and($activity->properties->get('reason'))->toBe('First quarter opened');
});

it('rejects activating a course from an invalid source state', function (CourseState $state) {
    $course = Course::factory()->create(['state' => $state]);

    expect(fn () => $course->advanceToActive())->toThrow(DomainException::class)
        ->and($course->refresh()->state)->toBe($state)
        ->and(Activity::where('log_name', 'course_state')->count())->toBe(0);
})->with([
    CourseState::CREATED,
    CourseState::QUARTERS_CONFIGURED,
    CourseState::DECISIONS_CONFIGURED,
    CourseState::DEMAND_GENERATED,
    CourseState::FACULTY_ASSIGNED,
    CourseState::DEPLOYED_TO_FACULTY,
    CourseState::FACULTY_STUDENTS_INVITED,
    CourseState::FACULTY_GROUPS_FORMED,
    CourseState::COMPLETED,
]);
