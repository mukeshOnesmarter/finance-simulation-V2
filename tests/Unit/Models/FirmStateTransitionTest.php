<?php

use App\Enums\FirmState;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(Tests\TestCase::class, RefreshDatabase::class);

function latestFirmActivity(): Activity
{
    return Activity::query()->where('log_name', 'firm_state')->latest('id')->firstOrFail();
}

it('marks firms automated active and disbanded with activity logs', function () {
    $firm = Firm::factory()->create();
    $actor = User::factory()->create();

    $firm->markAutomated($actor, 'automation enabled');
    $activity = latestFirmActivity();

    expect($firm->refresh()->state)->toBe(FirmState::AUTOMATED)
        ->and($firm->is_automated)->toBeTrue()
        ->and($activity->subject->is($firm))->toBeTrue()
        ->and($activity->causer->is($actor))->toBeTrue()
        ->and($activity->properties->get('old_state'))->toBe(FirmState::ACTIVE->value)
        ->and($activity->properties->get('new_state'))->toBe(FirmState::AUTOMATED->value)
        ->and($activity->properties->get('reason'))->toBe('automation enabled');

    $firm->markActive();
    expect($firm->refresh()->state)->toBe(FirmState::ACTIVE)
        ->and($firm->is_automated)->toBeFalse();

    $firm->disband();
    expect($firm->refresh()->state)->toBe(FirmState::DISBANDED)
        ->and(Activity::where('log_name', 'firm_state')->count())->toBe(3);
});
