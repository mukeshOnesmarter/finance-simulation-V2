<?php

use App\Models\AcquisitionBid;
use App\Models\BidScore;
use App\Models\Course;
use App\Models\Firm;
use App\Models\User;
use App\Services\Cfx\CfxBidScoringService;

function cfxReasoningGradingService(): CfxBidScoringService
{
    return app(CfxBidScoringService::class);
}

function cfxReasoningGradingCourse(): Course
{
    return Course::factory()->create(['name' => 'CFX Reasoning Grading Course']);
}

function cfxReasoningGradingFirm(Course $course, int $firmNumber): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => "Firm {$firmNumber}",
    ]);
}

function cfxReasoningGradingBid(?Course $course = null): AcquisitionBid
{
    $course ??= cfxReasoningGradingCourse();
    $bidder = cfxReasoningGradingFirm($course, 1);
    $target = cfxReasoningGradingFirm($course, 2);

    return AcquisitionBid::query()->create([
        'course_id' => $course->id,
        'bidding_firm_id' => $bidder->id,
        'target_firm_id' => $target->id,
        'bid_amount' => 1000,
        'financing_method' => 'debt',
        'reasoning_weakness_signals' => 'Signals.',
        'reasoning_hidden_value' => 'Value.',
        'reasoning_accounting_elections' => 'Elections.',
        'reasoning_valuation_method' => 'Method.',
        'submitted_at' => now(),
    ]);
}

function cfxReasoningGrades(array $overrides = []): array
{
    return array_merge([
        'weakness_signals' => 80,
        'hidden_value' => 75,
        'accounting_elections' => 90,
        'valuation_method' => 85,
    ], $overrides);
}

function expectCfxReasoningScoreClose(float|string $actual, float $expected, float $tolerance = 0.0001): void
{
    expect(abs((float) $actual - $expected))->toBeLessThan($tolerance);
}

it('computes reasoning quality score as the average of four grades', function () {
    expectCfxReasoningScoreClose(cfxReasoningGradingService()->computeReasoningQualityScore([
        'weakness_signals' => 100,
        'hidden_value' => 80,
        'accounting_elections' => 60,
        'valuation_method' => 40,
    ]), 70.0);
});

it('grades 80 75 90 and 85 as 82.5', function () {
    expectCfxReasoningScoreClose(cfxReasoningGradingService()->computeReasoningQualityScore(cfxReasoningGrades()), 82.5);
});

it('accepts decimal grades', function () {
    $score = cfxReasoningGradingService()->computeReasoningQualityScore(cfxReasoningGrades([
        'weakness_signals' => 80.5,
        'hidden_value' => 75.25,
    ]));

    expectCfxReasoningScoreClose($score, 82.6875);
});

it('rejects missing section', function () {
    $grades = cfxReasoningGrades();
    unset($grades['hidden_value']);

    expect(fn () => cfxReasoningGradingService()->validateReasoningGrades($grades))
        ->toThrow(InvalidArgumentException::class, 'Reasoning grade section hidden_value is required.');
});

it('rejects unknown section', function () {
    expect(fn () => cfxReasoningGradingService()->validateReasoningGrades(cfxReasoningGrades([
        'unexpected_section' => 50,
    ])))->toThrow(InvalidArgumentException::class, 'Unknown reasoning grade section: unexpected_section.');
});

it('rejects non numeric grade', function () {
    expect(fn () => cfxReasoningGradingService()->validateReasoningGrades(cfxReasoningGrades([
        'valuation_method' => 'excellent',
    ])))->toThrow(InvalidArgumentException::class, 'Reasoning grade section valuation_method must be numeric.');
});

it('rejects negative grade', function () {
    expect(fn () => cfxReasoningGradingService()->validateReasoningGrades(cfxReasoningGrades([
        'weakness_signals' => -1,
    ])))->toThrow(InvalidArgumentException::class, 'Reasoning grade section weakness_signals must be at least 0.');
});

it('rejects grade above 100', function () {
    expect(fn () => cfxReasoningGradingService()->validateReasoningGrades(cfxReasoningGrades([
        'hidden_value' => 100.01,
    ])))->toThrow(InvalidArgumentException::class, 'Reasoning grade section hidden_value must be at most 100.');
});

it('creates BidScore when grading if none exists', function () {
    $bid = cfxReasoningGradingBid();

    $score = cfxReasoningGradingService()->gradeBidReasoning($bid, cfxReasoningGrades());

    expect($score)->toBeInstanceOf(BidScore::class)
        ->and($score->bid_id)->toBe($bid->id)
        ->and(BidScore::query()->count())->toBe(1);
});

it('updates existing BidScore when grading', function () {
    $bid = cfxReasoningGradingBid();
    $existing = BidScore::query()->create([
        'bid_id' => $bid->id,
        'proximity_score' => 91.25,
    ]);

    $score = cfxReasoningGradingService()->gradeBidReasoning($bid, cfxReasoningGrades());

    expect($score->id)->toBe($existing->id)
        ->and(BidScore::query()->count())->toBe(1);
});

it('preserves proximity score when reasoning grades are added', function () {
    $bid = cfxReasoningGradingBid();
    BidScore::query()->create([
        'bid_id' => $bid->id,
        'proximity_score' => 91.25,
    ]);

    $score = cfxReasoningGradingService()->gradeBidReasoning($bid, cfxReasoningGrades());

    expect((float) $score->proximity_score)->toBe(91.25);
});

it('persists reasoning grades by section', function () {
    $bid = cfxReasoningGradingBid();

    $score = cfxReasoningGradingService()->gradeBidReasoning($bid, cfxReasoningGrades());

    expect($score->reasoning_grades_by_section)->toEqual([
        'weakness_signals' => 80.0,
        'hidden_value' => 75.0,
        'accounting_elections' => 90.0,
        'valuation_method' => 85.0,
    ]);
});

it('persists reasoning quality score', function () {
    $bid = cfxReasoningGradingBid();

    $score = cfxReasoningGradingService()->gradeBidReasoning($bid, cfxReasoningGrades());

    expectCfxReasoningScoreClose($score->reasoning_quality_score, 82.5);
});

it('populates graded timestamp', function () {
    $bid = cfxReasoningGradingBid();

    $score = cfxReasoningGradingService()->gradeBidReasoning($bid, cfxReasoningGrades());

    expect($score->graded_at)->not->toBeNull();
});

it('stores graded by user when actor is provided', function () {
    $bid = cfxReasoningGradingBid();
    $actor = User::factory()->create();

    $score = cfxReasoningGradingService()->gradeBidReasoning($bid, cfxReasoningGrades(), $actor);

    expect($score->graded_by_user_id)->toBe($actor->id);
});

it('regrading updates reasoning quality score', function () {
    $bid = cfxReasoningGradingBid();
    $first = cfxReasoningGradingService()->gradeBidReasoning($bid, cfxReasoningGrades());
    $second = cfxReasoningGradingService()->gradeBidReasoning($bid, cfxReasoningGrades([
        'weakness_signals' => 100,
        'hidden_value' => 100,
        'accounting_elections' => 100,
        'valuation_method' => 100,
    ]));

    expect($second->id)->toBe($first->id);
    expectCfxReasoningScoreClose($second->reasoning_quality_score, 100.0);
});

it('leaves composite score null', function () {
    $bid = cfxReasoningGradingBid();

    $score = cfxReasoningGradingService()->gradeBidReasoning($bid, cfxReasoningGrades());

    expect($score->composite_score)->toBeNull();
});

it('returns required reasoning sections', function () {
    expect(cfxReasoningGradingService()->getRequiredReasoningSections())->toBe([
        'weakness_signals',
        'hidden_value',
        'accounting_elections',
        'valuation_method',
    ]);
});
