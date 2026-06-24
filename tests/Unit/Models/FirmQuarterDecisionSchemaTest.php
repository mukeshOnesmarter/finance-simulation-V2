<?php

use App\Models\CourseQuarter;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('creates firm quarter decisions with uuid ids and empty decision defaults', function () {
    $decision = FirmQuarterDecision::factory()->create();

    expect(Str::isUuid($decision->id))->toBeTrue()
        ->and($decision->decisions)->toBe([])
        ->and($decision->submitted_at)->toBeNull()
        ->and($decision->locked_at)->toBeNull();
});

it('persists and casts custom decision payloads and timestamps', function () {
    $submittedAt = now()->subMinute();
    $lockedAt = now();

    $decision = FirmQuarterDecision::factory()->create([
        'decisions' => [
            'price' => 199,
            'forecast' => ['units' => 1200],
        ],
        'submitted_at' => $submittedAt,
        'locked_at' => $lockedAt,
    ])->refresh();

    expect($decision->decisions)->toBe([
        'price' => 199,
        'forecast' => ['units' => 1200],
    ])
        ->and($decision->submitted_at?->toDateTimeString())->toBe($submittedAt->toDateTimeString())
        ->and($decision->locked_at?->toDateTimeString())->toBe($lockedAt->toDateTimeString());
});

it('relates decisions to course quarters firms and submitting users', function () {
    $courseQuarter = CourseQuarter::factory()->create();
    $firm = Firm::factory()->create();
    $submitter = User::factory()->create();

    $decision = FirmQuarterDecision::factory()
        ->forCourseQuarter($courseQuarter)
        ->forFirm($firm)
        ->submitted($submitter)
        ->create(['category' => 'pricing']);

    expect($decision->courseQuarter->is($courseQuarter))->toBeTrue()
        ->and($decision->firm->is($firm))->toBeTrue()
        ->and($decision->submittedBy->is($submitter))->toBeTrue()
        ->and($courseQuarter->firmQuarterDecisions()->whereKey($decision->id)->exists())->toBeTrue()
        ->and($firm->quarterDecisions()->whereKey($decision->id)->exists())->toBeTrue()
        ->and($submitter->submittedFirmQuarterDecisions()->whereKey($decision->id)->exists())->toBeTrue();
});

it('sets submitted by user to null when the submitting user is deleted', function () {
    $submitter = User::factory()->create();
    $decision = FirmQuarterDecision::factory()->submitted($submitter)->create();

    $submitter->delete();

    expect($decision->refresh()->submitted_by_user_id)->toBeNull();
});

it('prevents duplicate firm quarter category decisions', function () {
    $courseQuarter = CourseQuarter::factory()->create();
    $firm = Firm::factory()->create();

    FirmQuarterDecision::factory()
        ->forCourseQuarter($courseQuarter)
        ->forFirm($firm)
        ->create(['category' => 'forecasting']);

    expect(fn () => FirmQuarterDecision::factory()
        ->forCourseQuarter($courseQuarter)
        ->forFirm($firm)
        ->create(['category' => 'forecasting']))->toThrow(QueryException::class);
});

it('cascades decisions when course quarters are deleted', function () {
    $courseQuarter = CourseQuarter::factory()->create();
    $decision = FirmQuarterDecision::factory()->forCourseQuarter($courseQuarter)->create();

    $courseQuarter->delete();

    expect(FirmQuarterDecision::query()->whereKey($decision->id)->exists())->toBeFalse();
});

it('cascades decisions when firms are deleted', function () {
    $firm = Firm::factory()->create();
    $decision = FirmQuarterDecision::factory()->forFirm($firm)->create();

    $firm->delete();

    expect(FirmQuarterDecision::query()->whereKey($decision->id)->exists())->toBeFalse();
});

