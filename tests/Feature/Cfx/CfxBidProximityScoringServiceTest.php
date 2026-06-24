<?php

use App\Models\AcquisitionBid;
use App\Models\BidScore;
use App\Models\Course;
use App\Models\Firm;
use App\Models\IntrinsicValuation;
use App\Services\Cfx\CfxBidScoringService;
use Illuminate\Support\Facades\Schema;

function cfxBidScoringService(): CfxBidScoringService
{
    return app(CfxBidScoringService::class);
}

function cfxBidScoringCourse(): Course
{
    return Course::factory()->create(['name' => 'CFX Bid Scoring Course']);
}

function cfxBidScoringFirm(Course $course, int $firmNumber, ?string $name = null): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name ?? "Firm {$firmNumber}",
    ]);
}

function cfxBidScoringValuation(Course $course, Firm $targetFirm, float $groundTruth = 1000.0): IntrinsicValuation
{
    return IntrinsicValuation::query()->create([
        'course_id' => $course->id,
        'target_firm_id' => $targetFirm->id,
        'baseline_value' => $groundTruth,
        'faculty_adjustment_amount' => 0,
        'faculty_adjustment_rationale' => 'No adjustment',
        'adjusted_value' => $groundTruth,
        'dcf_inputs_snapshot' => ['historical_cash_flows' => [100, 110, 121]],
        'computed_at' => now(),
    ]);
}

function cfxBidScoringBid(Course $course, Firm $biddingFirm, ?Firm $targetFirm, ?float $bidAmount = 1000.0): AcquisitionBid
{
    return AcquisitionBid::query()->create([
        'course_id' => $course->id,
        'bidding_firm_id' => $biddingFirm->id,
        'target_firm_id' => $targetFirm?->id,
        'bid_amount' => $bidAmount,
        'financing_method' => $targetFirm === null ? null : 'debt',
        'reasoning_weakness_signals' => $targetFirm === null ? null : 'Signals.',
        'reasoning_hidden_value' => $targetFirm === null ? null : 'Value.',
        'reasoning_accounting_elections' => $targetFirm === null ? null : 'Elections.',
        'reasoning_valuation_method' => $targetFirm === null ? null : 'Method.',
        'submitted_at' => now(),
    ]);
}

function expectCfxBidScoreClose(float|string $actual, float $expected, float $tolerance = 0.05): void
{
    expect(abs((float) $actual - $expected))->toBeLessThan($tolerance);
}

it('creates the bid scores schema', function () {
    expect(Schema::hasTable('bid_scores'))->toBeTrue();

    foreach ([
        'id',
        'bid_id',
        'proximity_score',
        'reasoning_quality_score',
        'composite_score',
        'proximity_weight',
        'reasoning_weight',
        'reasoning_grades_by_section',
        'graded_at',
        'graded_by_user_id',
        'created_at',
        'updated_at',
    ] as $column) {
        expect(Schema::hasColumn('bid_scores', $column))->toBeTrue();
    }
});

it('scores a perfect bid at 100', function () {
    expect(cfxBidScoringService()->computeProximityScore(1000.0, 1000.0))->toBe(100.0);
});

it('scores five percent underbid near 90.48', function () {
    expectCfxBidScoreClose(cfxBidScoringService()->computeProximityScore(950.0, 1000.0), 90.48);
});

it('scores five percent overbid near 90.48', function () {
    expectCfxBidScoreClose(cfxBidScoringService()->computeProximityScore(1050.0, 1000.0), 90.48);
});

it('scores fifty percent off near 36.79', function () {
    expectCfxBidScoreClose(cfxBidScoringService()->computeProximityScore(500.0, 1000.0), 36.79);
});

it('scores one hundred percent off near 13.53', function () {
    expectCfxBidScoreClose(cfxBidScoringService()->computeProximityScore(2000.0, 1000.0), 13.53);
});

it('scores two hundred percent off below five', function () {
    expect(cfxBidScoringService()->computeProximityScore(3000.0, 1000.0))->toBeLessThan(5.0);
});

it('scores overbid and underbid with same relative error equally', function () {
    $under = cfxBidScoringService()->computeProximityScore(800.0, 1000.0);
    $over = cfxBidScoringService()->computeProximityScore(1200.0, 1000.0);

    expectCfxBidScoreClose($under, $over, 0.000001);
});

it('scores no bid and zero bid at zero', function () {
    expect(cfxBidScoringService()->computeProximityScore(0.0, 1000.0))->toBe(0.0)
        ->and(cfxBidScoringService()->computeProximityScore(-1.0, 1000.0))->toBe(0.0);
});

it('scores zero ground truth at zero', function () {
    expect(cfxBidScoringService()->computeProximityScore(1000.0, 0.0))->toBe(0.0)
        ->and(cfxBidScoringService()->computeProximityScore(1000.0, -1.0))->toBe(0.0);
});

it('missing intrinsic valuation produces safe zero persisted score', function () {
    $course = cfxBidScoringCourse();
    $bidder = cfxBidScoringFirm($course, 1);
    $target = cfxBidScoringFirm($course, 2);
    $bid = cfxBidScoringBid($course, $bidder, $target, 1000.0);

    $score = cfxBidScoringService()->scoreBidProximity($bid);

    expect((float) $score->proximity_score)->toBe(0.0);
});

it('scoreBidProximity persists a BidScore row', function () {
    $course = cfxBidScoringCourse();
    $bidder = cfxBidScoringFirm($course, 1);
    $target = cfxBidScoringFirm($course, 2);
    cfxBidScoringValuation($course, $target, 1000.0);
    $bid = cfxBidScoringBid($course, $bidder, $target, 950.0);

    $score = cfxBidScoringService()->scoreBidProximity($bid);

    expect($score)->toBeInstanceOf(BidScore::class)
        ->and($score->bid_id)->toBe($bid->id)
        ->and(BidScore::query()->count())->toBe(1);
});

it('rerunning scoreBidProximity updates the existing row without duplicating', function () {
    $course = cfxBidScoringCourse();
    $bidder = cfxBidScoringFirm($course, 1);
    $target = cfxBidScoringFirm($course, 2);
    cfxBidScoringValuation($course, $target, 1000.0);
    $bid = cfxBidScoringBid($course, $bidder, $target, 950.0);
    $first = cfxBidScoringService()->scoreBidProximity($bid);

    $bid->forceFill(['bid_amount' => 1000.0])->save();
    $second = cfxBidScoringService()->scoreBidProximity($bid->refresh());

    expect($second->id)->toBe($first->id)
        ->and((float) $second->proximity_score)->toBe(100.0)
        ->and(BidScore::query()->count())->toBe(1);
});

it('scores all submitted bids in a course', function () {
    $course = cfxBidScoringCourse();
    $firmA = cfxBidScoringFirm($course, 1);
    $firmB = cfxBidScoringFirm($course, 2);
    $firmC = cfxBidScoringFirm($course, 3);
    cfxBidScoringValuation($course, $firmC, 1000.0);
    $bidA = cfxBidScoringBid($course, $firmA, $firmC, 1000.0);
    $bidB = cfxBidScoringBid($course, $firmB, $firmC, 500.0);

    $scores = cfxBidScoringService()->scoreAllBidProximitiesForCourse($course);

    expect($scores)->toHaveCount(2)
        ->and($scores->pluck('bid_id')->all())->toBe([$bidA->id, $bidB->id])
        ->and(BidScore::query()->count())->toBe(2);
});

it('same target can have multiple bidder scores independently', function () {
    $course = cfxBidScoringCourse();
    $firmA = cfxBidScoringFirm($course, 1);
    $firmB = cfxBidScoringFirm($course, 2);
    $target = cfxBidScoringFirm($course, 3);
    cfxBidScoringValuation($course, $target, 1000.0);
    $bidA = cfxBidScoringBid($course, $firmA, $target, 950.0);
    $bidB = cfxBidScoringBid($course, $firmB, $target, 1100.0);

    $scoreA = cfxBidScoringService()->scoreBidProximity($bidA);
    $scoreB = cfxBidScoringService()->scoreBidProximity($bidB);

    expect($scoreA->id)->not->toBe($scoreB->id)
        ->and($scoreA->bid_id)->toBe($bidA->id)
        ->and($scoreB->bid_id)->toBe($bidB->id);
});

it('BidScore belongs to AcquisitionBid', function () {
    $course = cfxBidScoringCourse();
    $bidder = cfxBidScoringFirm($course, 1);
    $target = cfxBidScoringFirm($course, 2);
    cfxBidScoringValuation($course, $target, 1000.0);
    $bid = cfxBidScoringBid($course, $bidder, $target, 1000.0);

    $score = cfxBidScoringService()->scoreBidProximity($bid);

    expect($score->bid)->toBeInstanceOf(AcquisitionBid::class)
        ->and($score->bid->id)->toBe($bid->id);
});
