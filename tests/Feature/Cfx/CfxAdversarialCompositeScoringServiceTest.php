<?php

use App\Enums\CourseState;
use App\Models\AcquisitionBid;
use App\Models\BidScore;
use App\Models\Course;
use App\Models\Firm;
use App\Models\Scenario;
use App\Services\Cfx\CfxBidScoringService;
use App\Services\Cfx\CfxScenarioConfigService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxCompositeScoringService(): CfxBidScoringService
{
    return app(CfxBidScoringService::class);
}

function cfxCompositeScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxCompositeCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxCompositeScenario())->create([
        'name' => 'CFX Composite Scoring Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxCompositeFirm(Course $course, int $firmNumber, ?string $name = null): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name ?? "Firm {$firmNumber}",
    ]);
}

function cfxCompositeBid(Course $course, Firm $bidder, Firm $target, float $amount = 1000.0): AcquisitionBid
{
    return AcquisitionBid::query()->create([
        'course_id' => $course->id,
        'bidding_firm_id' => $bidder->id,
        'target_firm_id' => $target->id,
        'bid_amount' => $amount,
        'financing_method' => 'debt',
        'reasoning_weakness_signals' => 'Signals.',
        'reasoning_hidden_value' => 'Value.',
        'reasoning_accounting_elections' => 'Elections.',
        'reasoning_valuation_method' => 'Method.',
        'submitted_at' => now(),
    ]);
}

function cfxCompositeBidScore(AcquisitionBid $bid, ?float $proximity = 80.0, ?float $reasoning = 70.0): BidScore
{
    return BidScore::query()->create([
        'bid_id' => $bid->id,
        'proximity_score' => $proximity,
        'reasoning_quality_score' => $reasoning,
    ]);
}

function expectCfxCompositeClose(float|string|null $actual, float $expected, float $tolerance = 0.0001): void
{
    expect(abs((float) $actual - $expected))->toBeLessThan($tolerance);
}

it('computes adversarial composite score with default forty sixty weights', function () {
    $score = cfxCompositeScoringService()->computeAdversarialCompositeScore(80.0, 70.0);

    expectCfxCompositeClose($score, 74.0);
});

it('returns default adversarial weights from CFX config', function () {
    $weights = cfxCompositeScoringService()->getAdversarialWeightsForCourse(cfxCompositeCourse());

    expect($weights)->toBe([
        'proximity_weight' => 0.4,
        'reasoning_weight' => 0.6,
    ]);
});

it('respects custom adversarial weights from CFX config', function () {
    $scenario = cfxCompositeScenario();
    app(CfxScenarioConfigService::class)->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'adversarial_proximity_weight' => 0.25,
        'adversarial_reasoning_weight' => 0.75,
    ]);
    $course = cfxCompositeCourse($scenario);
    $weights = cfxCompositeScoringService()->getAdversarialWeightsForCourse($course);
    $score = cfxCompositeScoringService()->computeAdversarialCompositeScore(80.0, 70.0, [
        'adversarial_proximity_weight' => $weights['proximity_weight'],
        'adversarial_reasoning_weight' => $weights['reasoning_weight'],
    ]);

    expect($weights)->toBe([
        'proximity_weight' => 0.25,
        'reasoning_weight' => 0.75,
    ]);
    expectCfxCompositeClose($score, 72.5);
});

it('treats missing proximity score as zero', function () {
    $course = cfxCompositeCourse();
    $bidder = cfxCompositeFirm($course, 1);
    $target = cfxCompositeFirm($course, 2);
    $bid = cfxCompositeBid($course, $bidder, $target);
    cfxCompositeBidScore($bid, null, 70.0);

    $score = cfxCompositeScoringService()->scoreBidComposite($bid);

    expectCfxCompositeClose($score->composite_score, 42.0);
});

it('treats missing reasoning quality score as zero', function () {
    $course = cfxCompositeCourse();
    $bidder = cfxCompositeFirm($course, 1);
    $target = cfxCompositeFirm($course, 2);
    $bid = cfxCompositeBid($course, $bidder, $target);
    cfxCompositeBidScore($bid, 80.0, null);

    $score = cfxCompositeScoringService()->scoreBidComposite($bid);

    expectCfxCompositeClose($score->composite_score, 32.0);
});

it('persists composite score and weights', function () {
    $course = cfxCompositeCourse();
    $bidder = cfxCompositeFirm($course, 1);
    $target = cfxCompositeFirm($course, 2);
    $bid = cfxCompositeBid($course, $bidder, $target);
    cfxCompositeBidScore($bid, 80.0, 70.0);

    $score = cfxCompositeScoringService()->scoreBidComposite($bid);

    expectCfxCompositeClose($score->composite_score, 74.0);
    expectCfxCompositeClose($score->proximity_weight, 0.4);
    expectCfxCompositeClose($score->reasoning_weight, 0.6);
});

it('preserves existing proximity and reasoning scores', function () {
    $course = cfxCompositeCourse();
    $bidder = cfxCompositeFirm($course, 1);
    $target = cfxCompositeFirm($course, 2);
    $bid = cfxCompositeBid($course, $bidder, $target);
    cfxCompositeBidScore($bid, 81.25, 72.5);

    $score = cfxCompositeScoringService()->scoreBidComposite($bid);

    expectCfxCompositeClose($score->proximity_score, 81.25);
    expectCfxCompositeClose($score->reasoning_quality_score, 72.5);
});

it('creates BidScore when missing', function () {
    $course = cfxCompositeCourse();
    $bidder = cfxCompositeFirm($course, 1);
    $target = cfxCompositeFirm($course, 2);
    $bid = cfxCompositeBid($course, $bidder, $target);

    $score = cfxCompositeScoringService()->scoreBidComposite($bid);

    expect($score)->toBeInstanceOf(BidScore::class)
        ->and($score->bid_id)->toBe($bid->id)
        ->and((float) $score->composite_score)->toBe(0.0);
});

it('rerunning composite scoring updates existing row without duplicating', function () {
    $course = cfxCompositeCourse();
    $bidder = cfxCompositeFirm($course, 1);
    $target = cfxCompositeFirm($course, 2);
    $bid = cfxCompositeBid($course, $bidder, $target);
    $existing = cfxCompositeBidScore($bid, 80.0, 70.0);
    $first = cfxCompositeScoringService()->scoreBidComposite($bid);
    $first->forceFill(['proximity_score' => 100.0, 'reasoning_quality_score' => 100.0])->save();
    $second = cfxCompositeScoringService()->scoreBidComposite($bid);

    expect($first->id)->toBe($existing->id)
        ->and($second->id)->toBe($existing->id)
        ->and(BidScore::query()->count())->toBe(1);
    expectCfxCompositeClose($second->composite_score, 100.0);
});

it('scores all bid composites for a course', function () {
    $course = cfxCompositeCourse();
    $firmA = cfxCompositeFirm($course, 1);
    $firmB = cfxCompositeFirm($course, 2);
    $target = cfxCompositeFirm($course, 3);
    $bidA = cfxCompositeBid($course, $firmA, $target);
    $bidB = cfxCompositeBid($course, $firmB, $target);
    cfxCompositeBidScore($bidA, 80.0, 70.0);
    cfxCompositeBidScore($bidB, 100.0, 100.0);

    $scores = cfxCompositeScoringService()->scoreAllBidCompositesForCourse($course);

    expect($scores)->toHaveCount(2)
        ->and($scores->pluck('bid_id')->all())->toBe([$bidA->id, $bidB->id]);
    expectCfxCompositeClose($scores[0]->composite_score, 74.0);
    expectCfxCompositeClose($scores[1]->composite_score, 100.0);
});

it('same target bid by multiple firms gets independent composite scores', function () {
    $course = cfxCompositeCourse();
    $firmA = cfxCompositeFirm($course, 1);
    $firmB = cfxCompositeFirm($course, 2);
    $target = cfxCompositeFirm($course, 3);
    $bidA = cfxCompositeBid($course, $firmA, $target);
    $bidB = cfxCompositeBid($course, $firmB, $target);
    cfxCompositeBidScore($bidA, 80.0, 70.0);
    cfxCompositeBidScore($bidB, 60.0, 90.0);

    $scoreA = cfxCompositeScoringService()->scoreBidComposite($bidA);
    $scoreB = cfxCompositeScoringService()->scoreBidComposite($bidB);

    expect($scoreA->id)->not->toBe($scoreB->id);
    expectCfxCompositeClose($scoreA->composite_score, 74.0);
    expectCfxCompositeClose($scoreB->composite_score, 78.0);
});

it('rejects invalid adversarial weight config through validation', function () {
    expect(fn () => cfxCompositeScoringService()->computeAdversarialCompositeScore(80.0, 70.0, [
        'adversarial_proximity_weight' => 0.8,
        'adversarial_reasoning_weight' => 0.3,
    ]))->toThrow(InvalidArgumentException::class, 'adversarial_weights must sum to 1.0.');
});
