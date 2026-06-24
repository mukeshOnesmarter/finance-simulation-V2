<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Models\AcquisitionBid;
use App\Models\BidScore;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CfxOverallScore;
use App\Models\CfxPostBidScore;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Services\Cfx\CfxOverallScoringService;
use App\Services\Cfx\CfxScenarioConfigService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxOverallScoringService(): CfxOverallScoringService
{
    return app(CfxOverallScoringService::class);
}

function cfxOverallScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxOverallCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', 'MANUFACTURING')
        ->firstOrFail();
}

function cfxOverallCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxOverallScenario())->create([
        'name' => 'CFX Overall Scoring Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxOverallQuarter(Course $course, int $quarterNumber): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
    ]);
}

function cfxOverallFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxOverallEngineResult(CourseQuarter $quarter, Firm $firm, array $payload): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => $payload,
        ]);
}

function cfxOverallBid(Course $course, Firm $bidder, Firm $target): AcquisitionBid
{
    return AcquisitionBid::query()->create([
        'course_id' => $course->id,
        'bidding_firm_id' => $bidder->id,
        'target_firm_id' => $target->id,
        'bid_amount' => 1000.0,
        'financing_method' => 'debt',
        'reasoning_weakness_signals' => 'Weakness Signals response.',
        'reasoning_hidden_value' => 'Hidden Value response.',
        'reasoning_accounting_elections' => 'Accounting Elections response.',
        'reasoning_valuation_method' => 'Valuation Method response.',
        'submitted_at' => now(),
    ]);
}

function cfxOverallBidScore(AcquisitionBid $bid, ?float $composite = 70.0): BidScore
{
    return BidScore::query()->create([
        'bid_id' => $bid->id,
        'proximity_score' => 75.0,
        'reasoning_quality_score' => 65.0,
        'composite_score' => $composite,
        'proximity_weight' => 0.4,
        'reasoning_weight' => 0.6,
    ]);
}

function cfxOverallPostBidScore(Course $course, CourseQuarter $quarter, Firm $firm, ?float $composite = 90.0): CfxPostBidScore
{
    return CfxPostBidScore::query()->create([
        'course_id' => $course->id,
        'course_quarter_id' => $quarter->id,
        'firm_id' => $firm->id,
        'operational_score' => 90.0,
        'capital_structure_score' => 85.0,
        'composite_score' => $composite,
        'score_inputs' => [],
        'computed_at' => now(),
    ]);
}

function cfxOverallFixture(?Scenario $scenario = null): array
{
    $course = cfxOverallCourse($scenario);
    $firm = cfxOverallFirm($course, 1, 'Atlas Components');
    $target = cfxOverallFirm($course, 2, 'Beacon Systems');

    return [$course, $firm, $target];
}

function expectCfxOverallClose(float|string|null $actual, float $expected, float $tolerance = 0.0001): void
{
    expect(abs((float) $actual - $expected))->toBeLessThan($tolerance);
}

it('creates the CFX overall scores schema', function () {
    expect(Schema::hasTable('cfx_overall_scores'))->toBeTrue()
        ->and(Schema::hasColumns('cfx_overall_scores', [
            'course_id',
            'firm_id',
            'build_score',
            'adversarial_score',
            'post_bid_score',
            'overall_score',
            'build_weight',
            'adversarial_weight',
            'post_bid_weight',
            'score_inputs',
            'computed_at',
        ]))->toBeTrue();
});

it('computes overall score with default thirty forty thirty weights', function () {
    $score = cfxOverallScoringService()->computeOverallScore(80.0, 70.0, 90.0);

    expectCfxOverallClose($score, 79.0);
});

it('returns default overall weights from CFX config', function () {
    $weights = cfxOverallScoringService()->getOverallWeightsForCourse(cfxOverallCourse());

    expect($weights)->toBe([
        'build_weight' => 0.3,
        'adversarial_weight' => 0.4,
        'post_bid_weight' => 0.3,
    ]);
});

it('respects custom overall weights from CFX config', function () {
    $scenario = cfxOverallScenario();
    app(CfxScenarioConfigService::class)->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'overall_build_weight' => 0.20,
        'overall_adversarial_weight' => 0.50,
        'overall_postbid_weight' => 0.30,
    ]);
    $course = cfxOverallCourse($scenario);
    $weights = cfxOverallScoringService()->getOverallWeightsForCourse($course);
    $score = cfxOverallScoringService()->computeOverallScore(80.0, 70.0, 90.0, [
        'overall_build_weight' => $weights['build_weight'],
        'overall_adversarial_weight' => $weights['adversarial_weight'],
        'overall_postbid_weight' => $weights['post_bid_weight'],
    ]);

    expect($weights)->toBe([
        'build_weight' => 0.2,
        'adversarial_weight' => 0.5,
        'post_bid_weight' => 0.3,
    ]);
    expectCfxOverallClose($score, 78.0);
});

it('rejects non CFX courses', function () {
    [$course, $firm] = cfxOverallFixture(cfxOverallCfScenario());

    expect(fn () => cfxOverallScoringService()->scoreFirm($course, $firm))
        ->toThrow(InvalidArgumentException::class, 'CFX overall scoring is available only for CFX courses.');
});

it('persists a CfxOverallScore row', function () {
    [$course, $firm, $target] = cfxOverallFixture();
    cfxOverallEngineResult(cfxOverallQuarter($course, 1), $firm, ['total_score' => 80.0]);
    cfxOverallBidScore(cfxOverallBid($course, $firm, $target), 70.0);
    cfxOverallPostBidScore($course, cfxOverallQuarter($course, 11), $firm, 90.0);

    $score = cfxOverallScoringService()->scoreFirm($course, $firm);

    expect($score)->toBeInstanceOf(CfxOverallScore::class)
        ->and($score->course_id)->toBe($course->id)
        ->and($score->firm_id)->toBe($firm->id);
    expectCfxOverallClose($score->overall_score, 79.0);
});

it('rerunning scoreFirm updates the existing row without duplicating', function () {
    [$course, $firm, $target] = cfxOverallFixture();
    $quarter = cfxOverallQuarter($course, 1);
    $result = cfxOverallEngineResult($quarter, $firm, ['total_score' => 80.0]);
    cfxOverallBidScore(cfxOverallBid($course, $firm, $target), 70.0);
    cfxOverallPostBidScore($course, cfxOverallQuarter($course, 11), $firm, 90.0);
    $first = cfxOverallScoringService()->scoreFirm($course, $firm);
    $result->forceFill(['results' => ['total_score' => 100.0]])->save();
    $second = cfxOverallScoringService()->scoreFirm($course, $firm);

    expect($second->id)->toBe($first->id)
        ->and(CfxOverallScore::query()->count())->toBe(1);
    expectCfxOverallClose($second->build_score, 100.0);
});

it('scores multiple firms for a course', function () {
    [$course, $firmA, $target] = cfxOverallFixture();
    $firmB = cfxOverallFirm($course, 3, 'Cascade Supply');
    cfxOverallEngineResult(cfxOverallQuarter($course, 1), $firmA, ['total_score' => 80.0]);
    cfxOverallEngineResult($course->quarters()->first(), $firmB, ['total_score' => 60.0]);
    cfxOverallBidScore(cfxOverallBid($course, $firmA, $target), 70.0);
    cfxOverallBidScore(cfxOverallBid($course, $firmB, $target), 80.0);
    cfxOverallPostBidScore($course, cfxOverallQuarter($course, 11), $firmA, 90.0);
    cfxOverallPostBidScore($course, $course->quarters()->where('quarter_number', 11)->first(), $firmB, 100.0);

    $scores = cfxOverallScoringService()->scoreAllFirmsForCourse($course);

    expect($scores)->toHaveCount(3)
        ->and(CfxOverallScore::query()->where('course_id', $course->id)->count())->toBe(3);
});

it('build score uses Build Phase EngineResult rows only', function () {
    [$course, $firm] = cfxOverallFixture();
    cfxOverallEngineResult(cfxOverallQuarter($course, 1), $firm, ['total_score' => 80.0]);
    cfxOverallEngineResult(cfxOverallQuarter($course, 2), $firm, ['overall_score' => 100.0]);
    cfxOverallEngineResult(cfxOverallQuarter($course, 7), $firm, ['total_score' => 10.0]);

    $score = cfxOverallScoringService()->computeBuildPhaseScore($course, $firm);

    expectCfxOverallClose($score, 90.0);
});

it('adversarial score uses BidScore composite score', function () {
    [$course, $firm, $target] = cfxOverallFixture();
    cfxOverallBidScore(cfxOverallBid($course, $firm, $target), 72.5);

    $score = cfxOverallScoringService()->computeAdversarialPhaseScore($course, $firm);

    expectCfxOverallClose($score, 72.5);
});

it('missing adversarial score safely returns zero and records flag', function () {
    [$course, $firm] = cfxOverallFixture();
    cfxOverallEngineResult(cfxOverallQuarter($course, 1), $firm, ['total_score' => 80.0]);

    $score = cfxOverallScoringService()->scoreFirm($course, $firm);

    expectCfxOverallClose($score->adversarial_score, 0.0);
    expect($score->score_inputs['missing_adversarial_score'])->toBeTrue();
});

it('post bid score averages multiple Post-Bid composite scores', function () {
    [$course, $firm] = cfxOverallFixture();
    cfxOverallPostBidScore($course, cfxOverallQuarter($course, 11), $firm, 80.0);
    cfxOverallPostBidScore($course, cfxOverallQuarter($course, 12), $firm, 100.0);

    $score = cfxOverallScoringService()->computePostBidPhaseScore($course, $firm);

    expectCfxOverallClose($score, 90.0);
});

it('missing Post-Bid score safely returns zero and records flag', function () {
    [$course, $firm] = cfxOverallFixture();
    cfxOverallEngineResult(cfxOverallQuarter($course, 1), $firm, ['total_score' => 80.0]);

    $score = cfxOverallScoringService()->scoreFirm($course, $firm);

    expectCfxOverallClose($score->post_bid_score, 0.0);
    expect($score->score_inputs['missing_post_bid_score'])->toBeTrue();
});

it('score inputs contain component scores weights and missing flags', function () {
    [$course, $firm, $target] = cfxOverallFixture();
    $engineResult = cfxOverallEngineResult(cfxOverallQuarter($course, 1), $firm, ['total_score' => 80.0]);
    $bidScore = cfxOverallBidScore(cfxOverallBid($course, $firm, $target), 70.0);
    $postBidScore = cfxOverallPostBidScore($course, cfxOverallQuarter($course, 11), $firm, 90.0);

    $score = cfxOverallScoringService()->scoreFirm($course, $firm);

    expectCfxOverallClose($score->score_inputs['component_scores']['build_score'], 80.0);
    expectCfxOverallClose($score->score_inputs['weights']['adversarial_weight'], 0.4);
    expect($score->score_inputs['build']['source_engine_result_ids'])->toBe([$engineResult->id]);
    expect($score->score_inputs['adversarial']['bid_score_id'])->toBe($bidScore->id);
    expect($score->score_inputs['post_bid']['source_post_bid_score_ids'])->toBe([$postBidScore->id]);
    expect($score->score_inputs['missing_build_score'])->toBeFalse()
        ->and($score->score_inputs['missing_adversarial_score'])->toBeFalse()
        ->and($score->score_inputs['missing_post_bid_score'])->toBeFalse();
});
