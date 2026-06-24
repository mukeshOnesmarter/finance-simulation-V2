<?php

use App\Enums\CourseQuarterState;
use App\Models\CourseQuarter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('defaults new course quarters to locked for the decision workflow', function () {
    $quarter = CourseQuarter::factory()->create(['state' => null]);

    expect($quarter->refresh()->state)->toBe(CourseQuarterState::LOCKED);
});

it('supports faculty open and close references', function () {
    $openingFaculty = User::factory()->create();
    $closingFaculty = User::factory()->create();
    $quarter = CourseQuarter::factory()->create([
        'opened_by_faculty_id' => $openingFaculty->id,
        'closed_by_faculty_id' => $closingFaculty->id,
    ]);

    expect(Schema::hasColumns('course_quarters', ['opened_by_faculty_id', 'closed_by_faculty_id']))->toBeTrue()
        ->and($quarter->openedByFaculty->is($openingFaculty))->toBeTrue()
        ->and($quarter->closedByFaculty->is($closingFaculty))->toBeTrue();
});

it('casts opened and closed timestamps as datetimes', function () {
    $quarter = CourseQuarter::factory()->create([
        'opened_at' => '2026-05-22 09:15:00',
        'closed_at' => '2026-05-23 17:45:00',
    ]);

    expect($quarter->opened_at)->toBeInstanceOf(\Illuminate\Support\Carbon::class)
        ->and($quarter->closed_at)->toBeInstanceOf(\Illuminate\Support\Carbon::class);
});

it('preserves legacy course quarter enum values while adding decision workflow states', function () {
    expect(CourseQuarterState::LOCKED->value)->toBe('LOCKED')
        ->and(CourseQuarterState::OPEN->value)->toBe('OPEN')
        ->and(CourseQuarterState::CLOSED->value)->toBe('CLOSED')
        ->and(CourseQuarterState::PENDING->value)->toBe('PENDING')
        ->and(CourseQuarterState::CLOSED_DECISIONS->value)->toBe('CLOSED_DECISIONS')
        ->and(CourseQuarterState::CLOSED_PROCESSING->value)->toBe('CLOSED_PROCESSING')
        ->and(CourseQuarterState::CLOSED_RELEASED->value)->toBe('CLOSED_RELEASED');
});