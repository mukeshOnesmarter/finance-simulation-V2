<?php

use App\Enums\CourseQuarterState;
use App\Models\CourseQuarter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(Tests\TestCase::class, RefreshDatabase::class);

function latestCourseQuarterActivity(): Activity
{
    return Activity::query()->where('log_name', 'course_quarter_state')->latest('id')->firstOrFail();
}

it('advances course quarter state in sequence sets timestamps and logs transitions', function () {
    $quarter = CourseQuarter::factory()->create(['state' => CourseQuarterState::PENDING]);
    $actor = User::factory()->create();

    $quarter->open($actor, 'opening quarter');
    $activity = latestCourseQuarterActivity();

    expect($quarter->refresh()->state)->toBe(CourseQuarterState::OPEN)
        ->and($quarter->opened_at)->not->toBeNull()
        ->and($activity->subject->is($quarter))->toBeTrue()
        ->and($activity->subject_type)->toBe(CourseQuarter::class)
        ->and($activity->subject_id)->toBe((string) $quarter->id)
        ->and($activity->causer->is($actor))->toBeTrue()
        ->and($activity->causer_type)->toBe(User::class)
        ->and($activity->causer_id)->toBe($actor->id)
        ->and($activity->properties->get('old_state'))->toBe(CourseQuarterState::PENDING->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseQuarterState::OPEN->value)
        ->and($activity->properties->get('reason'))->toBe('opening quarter');

    $quarter->closeDecisions();
    expect($quarter->refresh()->state)->toBe(CourseQuarterState::CLOSED_DECISIONS)
        ->and($quarter->closed_at)->not->toBeNull();

    $quarter->startProcessing();
    expect($quarter->refresh()->state)->toBe(CourseQuarterState::CLOSED_PROCESSING);

    $quarter->release();
    expect($quarter->refresh()->state)->toBe(CourseQuarterState::CLOSED_RELEASED)
        ->and($quarter->released_at)->not->toBeNull()
        ->and(Activity::where('log_name', 'course_quarter_state')->count())->toBe(4);
});

it('throws for out of order course quarter transitions', function () {
    $quarter = CourseQuarter::factory()->create(['state' => CourseQuarterState::PENDING]);

    expect(fn () => $quarter->startProcessing())->toThrow(\DomainException::class);
});

it('treats repeated quarter transitions to the current target as noops without logging', function () {
    $quarter = CourseQuarter::factory()->create(['state' => CourseQuarterState::PENDING]);

    $quarter->open();
    $quarter->open();

    expect($quarter->refresh()->state)->toBe(CourseQuarterState::OPEN)
        ->and(Activity::where('log_name', 'course_quarter_state')->count())->toBe(1);
});
