<?php

use App\Models\Course;
use App\Models\Firm;
use App\Models\IntrinsicValuation;
use App\Models\User;
use App\Services\Cfx\CfxGroundTruthAdjustmentService;

function cfxGroundTruthService(): CfxGroundTruthAdjustmentService
{
    return app(CfxGroundTruthAdjustmentService::class);
}

function cfxGroundTruthValuation(float $baselineValue = 1000.0, ?Course $course = null, ?Firm $firm = null): IntrinsicValuation
{
    $course ??= Course::factory()->create();
    $firm ??= Firm::factory()->for($course)->create();

    return IntrinsicValuation::query()->create([
        'course_id' => $course->id,
        'target_firm_id' => $firm->id,
        'baseline_value' => $baselineValue,
        'faculty_adjustment_amount' => 0,
        'faculty_adjustment_rationale' => 'No adjustment',
        'adjusted_value' => $baselineValue,
        'dcf_inputs_snapshot' => [
            'historical_cash_flows' => [100.0, 110.0, 121.0],
        ],
        'computed_at' => now(),
    ]);
}

function cfxGroundTruthRationale(): string
{
    return 'Faculty adjustment reflects documented strategic control value and normalized market risk.';
}

it('sets adjusted value equal to baseline for zero adjustment', function () {
    $valuation = cfxGroundTruthValuation(1250.0);

    $adjusted = cfxGroundTruthService()->applyAdjustment($valuation, 0.0, null);

    expect((float) $adjusted->adjusted_value)->toBe(1250.0)
        ->and((float) $adjusted->faculty_adjustment_amount)->toBe(0.0);
});

it('stores no adjustment rationale for zero adjustment', function () {
    $valuation = cfxGroundTruthValuation();

    $adjusted = cfxGroundTruthService()->applyAdjustment($valuation, 0.0, 'Ignored custom rationale.');

    expect($adjusted->faculty_adjustment_rationale)->toBe('No adjustment');
});

it('increases adjusted value for positive adjustment', function () {
    $valuation = cfxGroundTruthValuation(1000.0);

    $adjusted = cfxGroundTruthService()->applyAdjustment($valuation, 150.0, cfxGroundTruthRationale());

    expect((float) $adjusted->faculty_adjustment_amount)->toBe(150.0)
        ->and((float) $adjusted->adjusted_value)->toBe(1150.0);
});

it('decreases adjusted value for negative adjustment', function () {
    $valuation = cfxGroundTruthValuation(1000.0);

    $adjusted = cfxGroundTruthService()->applyAdjustment($valuation, -175.0, cfxGroundTruthRationale());

    expect((float) $adjusted->faculty_adjustment_amount)->toBe(-175.0)
        ->and((float) $adjusted->adjusted_value)->toBe(825.0);
});

it('rejects negative adjustment that would make adjusted value negative', function () {
    $valuation = cfxGroundTruthValuation(100.0);

    expect(fn () => cfxGroundTruthService()->applyAdjustment($valuation, -101.0, cfxGroundTruthRationale()))
        ->toThrow(InvalidArgumentException::class, 'Adjusted ground truth value cannot be negative.');
});

it('rejects non-zero adjustment without rationale', function () {
    $valuation = cfxGroundTruthValuation();

    expect(fn () => cfxGroundTruthService()->applyAdjustment($valuation, 1.0, null))
        ->toThrow(InvalidArgumentException::class, 'Faculty adjustment rationale is required for non-zero adjustments.');
});

it('rejects non-zero adjustment with short rationale', function () {
    $valuation = cfxGroundTruthValuation();

    expect(fn () => cfxGroundTruthService()->applyAdjustment($valuation, 1.0, 'Too short.'))
        ->toThrow(InvalidArgumentException::class, 'Faculty adjustment rationale must be at least 50 characters.');
});

it('accepts non-zero adjustment with rationale of at least fifty characters', function () {
    $valuation = cfxGroundTruthValuation();

    $adjusted = cfxGroundTruthService()->applyAdjustment($valuation, 1.0, cfxGroundTruthRationale());

    expect($adjusted->faculty_adjustment_rationale)->toBe(cfxGroundTruthRationale());
});

it('populates adjusted timestamp', function () {
    $valuation = cfxGroundTruthValuation();

    $adjusted = cfxGroundTruthService()->applyAdjustment($valuation, 25.0, cfxGroundTruthRationale());

    expect($adjusted->adjusted_at)->not->toBeNull();
});

it('stores adjusted by user when actor is provided', function () {
    $valuation = cfxGroundTruthValuation();
    $actor = User::factory()->create();

    $adjusted = cfxGroundTruthService()->applyAdjustment($valuation, 25.0, cfxGroundTruthRationale(), $actor);

    expect($adjusted->adjusted_by_user_id)->toBe($actor->id);
});

it('clears adjustment to baseline and no adjustment rationale', function () {
    $valuation = cfxGroundTruthService()->applyAdjustment(
        cfxGroundTruthValuation(1000.0),
        250.0,
        cfxGroundTruthRationale(),
    );

    $cleared = cfxGroundTruthService()->clearAdjustment($valuation);

    expect((float) $cleared->faculty_adjustment_amount)->toBe(0.0)
        ->and((float) $cleared->adjusted_value)->toBe(1000.0)
        ->and($cleared->faculty_adjustment_rationale)->toBe('No adjustment');
});

it('returns adjusted value as ground truth', function () {
    $valuation = cfxGroundTruthService()->applyAdjustment(
        cfxGroundTruthValuation(1000.0),
        125.0,
        cfxGroundTruthRationale(),
    );

    expect(cfxGroundTruthService()->getGroundTruthValue($valuation))->toBe(1125.0);
});

it('falls back to baseline value when adjusted value is null', function () {
    $valuation = cfxGroundTruthValuation(875.0);
    $valuation->forceFill(['adjusted_value' => null])->save();

    expect(cfxGroundTruthService()->getGroundTruthValue($valuation->refresh()))->toBe(875.0);
});

it('adjusts multiple firms independently', function () {
    $course = Course::factory()->create();
    $firmA = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $firmB = Firm::factory()->for($course)->create(['firm_number' => 2]);
    $valuationA = cfxGroundTruthValuation(1000.0, $course, $firmA);
    $valuationB = cfxGroundTruthValuation(1000.0, $course, $firmB);

    $adjustedA = cfxGroundTruthService()->applyAdjustment($valuationA, 100.0, cfxGroundTruthRationale());
    $adjustedB = cfxGroundTruthService()->applyAdjustment($valuationB, -100.0, cfxGroundTruthRationale());

    expect((float) $adjustedA->adjusted_value)->toBe(1100.0)
        ->and((float) $adjustedB->adjusted_value)->toBe(900.0)
        ->and(IntrinsicValuation::query()->where('course_id', $course->id)->count())->toBe(2);
});
