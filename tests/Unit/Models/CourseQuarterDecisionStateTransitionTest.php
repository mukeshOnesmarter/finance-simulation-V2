<?php

use App\Enums\CourseQuarterState;
use App\Models\CourseQuarter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('opens a locked quarter for decisions with faculty audit metadata and activity', function () {
    $quarter = CourseQuarter::factory()->create(['state' => CourseQuarterState::LOCKED]);
    $actor = User::factory()->create();

    $quarter->openForDecisions($actor, 'Faculty opened Q1 decisions');

    $activity = Activity::query()
        ->where('log_name', 'course_quarter')
        ->where('subject_type', CourseQuarter::class)
        ->where('subject_id', (string) $quarter->id)
        ->latest('id')
        ->firstOrFail();

    expect($quarter->refresh()->state)->toBe(CourseQuarterState::OPEN)
        ->and($quarter->opened_at)->not->toBeNull()
        ->and($quarter->opened_by_faculty_id)->toBe($actor->id)
        ->and($activity->causer->is($actor))->toBeTrue()
        ->and($activity->properties->get('old_state'))->toBe(CourseQuarterState::LOCKED->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseQuarterState::OPEN->value)
        ->and($activity->properties->get('reason'))->toBe('Faculty opened Q1 decisions');
});

it('rejects opening a non locked quarter for decisions', function (CourseQuarterState $state) {
    $quarter = CourseQuarter::factory()->create(['state' => $state]);

    expect(fn () => $quarter->openForDecisions())->toThrow(DomainException::class)
        ->and($quarter->refresh()->state)->toBe($state);
})->with([
    CourseQuarterState::OPEN,
    CourseQuarterState::CLOSED,
    CourseQuarterState::PENDING,
    CourseQuarterState::CLOSED_DECISIONS,
    CourseQuarterState::CLOSED_PROCESSING,
    CourseQuarterState::CLOSED_RELEASED,
]);

it('closes an open quarter for decisions with faculty audit metadata and activity', function () {
    $quarter = CourseQuarter::factory()->create(['state' => CourseQuarterState::OPEN]);
    $actor = User::factory()->create();

    $quarter->closeForDecisions($actor, 'Faculty closed Q1 decisions');

    $activity = Activity::query()
        ->where('log_name', 'course_quarter')
        ->where('subject_type', CourseQuarter::class)
        ->where('subject_id', (string) $quarter->id)
        ->latest('id')
        ->firstOrFail();

    expect($quarter->refresh()->state)->toBe(CourseQuarterState::CLOSED)
        ->and($quarter->closed_at)->not->toBeNull()
        ->and($quarter->closed_by_faculty_id)->toBe($actor->id)
        ->and($activity->causer->is($actor))->toBeTrue()
        ->and($activity->properties->get('old_state'))->toBe(CourseQuarterState::OPEN->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseQuarterState::CLOSED->value)
        ->and($activity->properties->get('reason'))->toBe('Faculty closed Q1 decisions');
});

it('rejects closing a non open quarter for decisions', function (CourseQuarterState $state) {
    $quarter = CourseQuarter::factory()->create(['state' => $state]);

    expect(fn () => $quarter->closeForDecisions())->toThrow(DomainException::class)
        ->and($quarter->refresh()->state)->toBe($state);
})->with([
    CourseQuarterState::LOCKED,
    CourseQuarterState::CLOSED,
    CourseQuarterState::PENDING,
    CourseQuarterState::CLOSED_DECISIONS,
    CourseQuarterState::CLOSED_PROCESSING,
    CourseQuarterState::CLOSED_RELEASED,
]);
