<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CfxPostBidScore;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Services\Cfx\CfxPostBidScoringService;
use App\Services\Cfx\CfxScenarioConfigService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxPostBidCompositeService(): CfxPostBidScoringService
{
    return app(CfxPostBidScoringService::class);
}

function cfxPostBidCompositeScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxPostBidCompositeCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', 'MANUFACTURING')
        ->firstOrFail();
}

function cfxPostBidCompositeCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxPostBidCompositeScenario())->create([
        'name' => 'CFX Post-Bid Composite Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxPostBidCompositeQuarter(Course $course, int $quarterNumber = 11): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
    ]);
}

function cfxPostBidCompositeFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxPostBidCompositeEngineResult(CourseQuarter $quarter, Firm $firm, array $payload = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_merge(cfxPostBidCompositePayload(), $payload),
        ]);
}

function cfxPostBidCompositePayload(array $overrides = []): array
{
    return array_merge([
        'current_ratio' => 2.0,
        'debt_to_equity' => 0.5,
        'interest_coverage' => 10.0,
        'operating_margin' => 0.20,
        'net_margin' => 0.20,
        'revenue_growth' => 0.20,
        'roa' => 0.20,
        'net_revenue' => 50000000.0,
        'operating_income' => 10000000.0,
        'net_income' => 10000000.0,
        'bs_cash' => 10000000.0,
        'bs_curr_ltd' => 1000000.0,
        'bs_ltd' => 4000000.0,
        'bs_common' => 10000000.0,
        'bs_retained' => 0.0,
        'bs_curr_ni' => 0.0,
    ], $overrides);
}

function cfxPostBidCompositeFixture(?Scenario $scenario = null, int $quarterNumber = 11): array
{
    $course = cfxPostBidCompositeCourse($scenario);
    $quarter = cfxPostBidCompositeQuarter($course, $quarterNumber);
    $firm = cfxPostBidCompositeFirm($course, 1, 'Atlas Components');

    return [$course, $quarter, $firm];
}

function expectCfxPostBidCompositeClose(float|string|null $actual, float $expected, float $tolerance = 0.0001): void
{
    expect(abs((float) $actual - $expected))->toBeLessThan($tolerance);
}

it('net margin twenty percent produces net margin score 100', function () {
    $score = cfxPostBidCompositeService()->computeOperationalScore(['net_margin' => 0.20]);

    expectCfxPostBidCompositeClose($score['net_margin_score'], 100.0);
});

it('net margin ten percent produces net margin score 50', function () {
    $score = cfxPostBidCompositeService()->computeOperationalScore(['net_margin' => 0.10]);

    expectCfxPostBidCompositeClose($score['net_margin_score'], 50.0);
});

it('revenue growth zero percent produces revenue growth score 50', function () {
    $score = cfxPostBidCompositeService()->computeOperationalScore(['revenue_growth' => 0.0]);

    expectCfxPostBidCompositeClose($score['revenue_growth_score'], 50.0);
});

it('revenue growth twenty percent produces revenue growth score 100', function () {
    $score = cfxPostBidCompositeService()->computeOperationalScore(['revenue_growth' => 0.20]);

    expectCfxPostBidCompositeClose($score['revenue_growth_score'], 100.0);
});

it('revenue growth negative twenty percent produces revenue growth score 0', function () {
    $score = cfxPostBidCompositeService()->computeOperationalScore(['revenue_growth' => -0.20]);

    expectCfxPostBidCompositeClose($score['revenue_growth_score'], 0.0);
});

it('current ratio two produces current ratio score 100', function () {
    $score = cfxPostBidCompositeService()->computeOperationalScore(['current_ratio' => 2.0]);

    expectCfxPostBidCompositeClose($score['current_ratio_score'], 100.0);
});

it('current ratio one produces current ratio score 50', function () {
    $score = cfxPostBidCompositeService()->computeOperationalScore(['current_ratio' => 1.0]);

    expectCfxPostBidCompositeClose($score['current_ratio_score'], 50.0);
});

it('cash stability at two times buffer produces 100', function () {
    $score = cfxPostBidCompositeService()->computeOperationalScore(['cash' => 2000000.0]);

    expectCfxPostBidCompositeClose($score['cash_stability_score'], 100.0);
});

it('cash stability at one times buffer produces 50', function () {
    $score = cfxPostBidCompositeService()->computeOperationalScore(['cash' => 1000000.0]);

    expectCfxPostBidCompositeClose($score['cash_stability_score'], 50.0);
});

it('operational score uses Build Plan weighted components', function () {
    $score = cfxPostBidCompositeService()->computeOperationalScore([
        'net_margin' => 0.10,
        'revenue_growth' => 0.0,
        'current_ratio' => 1.0,
        'cash' => 1000000.0,
    ]);

    expectCfxPostBidCompositeClose($score['operational_score'], 50.0);
});

it('composite score uses default sixty forty weights', function () {
    $score = cfxPostBidCompositeService()->computePostBidCompositeScore(80.0, 50.0);

    expectCfxPostBidCompositeClose($score, 68.0);
});

it('custom Post-Bid weights from CFX config are respected', function () {
    $scenario = cfxPostBidCompositeScenario();
    app(CfxScenarioConfigService::class)->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'postbid_operational_weight' => 0.25,
        'postbid_capital_structure_weight' => 0.75,
    ]);
    $course = cfxPostBidCompositeCourse($scenario);

    $weights = cfxPostBidCompositeService()->getPostBidWeightsForCourse($course);
    $score = cfxPostBidCompositeService()->computePostBidCompositeScore(80.0, 50.0, [
        'postbid_operational_weight' => $weights['operational_weight'],
        'postbid_capital_structure_weight' => $weights['capital_structure_weight'],
    ]);

    expect($weights)->toBe([
        'operational_weight' => 0.25,
        'capital_structure_weight' => 0.75,
    ]);
    expectCfxPostBidCompositeClose($score, 57.5);
});

it('missing capital structure score is computed safely before composite scoring', function () {
    [$course, $quarter, $firm] = cfxPostBidCompositeFixture();
    cfxPostBidCompositeEngineResult($quarter, $firm);

    $score = cfxPostBidCompositeService()->scoreFirmPostBidComposite($course, $quarter, $firm);

    expect($score->capital_structure_score)->not->toBeNull()
        ->and($score->operational_score)->not->toBeNull()
        ->and($score->composite_score)->not->toBeNull();
});

it('scoreFirmPostBidComposite persists operational score', function () {
    [$course, $quarter, $firm] = cfxPostBidCompositeFixture();
    cfxPostBidCompositeEngineResult($quarter, $firm, [
        'operating_margin' => 0.10,
        'net_margin' => 0.10,
        'revenue_growth' => 0.0,
        'roa' => 0.10,
        'current_ratio' => 1.0,
        'bs_cash' => 1000000.0,
    ]);

    $score = cfxPostBidCompositeService()->scoreFirmPostBidComposite($course, $quarter, $firm);

    expectCfxPostBidCompositeClose($score->operational_score, 50.0);
});

it('scoreFirmPostBidComposite persists composite score', function () {
    [$course, $quarter, $firm] = cfxPostBidCompositeFixture();
    cfxPostBidCompositeEngineResult($quarter, $firm, [
        'operating_margin' => 0.10,
        'net_margin' => 0.10,
        'revenue_growth' => 0.0,
        'roa' => 0.10,
        'current_ratio' => 1.0,
        'bs_cash' => 1000000.0,
    ]);
    CfxPostBidScore::query()->create([
        'course_id' => $course->id,
        'course_quarter_id' => $quarter->id,
        'firm_id' => $firm->id,
        'capital_structure_score' => 50.0,
    ]);

    $score = cfxPostBidCompositeService()->scoreFirmPostBidComposite($course, $quarter, $firm);

    expectCfxPostBidCompositeClose($score->composite_score, 50.0);
});

it('score inputs include operational metrics and component scores', function () {
    [$course, $quarter, $firm] = cfxPostBidCompositeFixture();
    $engineResult = cfxPostBidCompositeEngineResult($quarter, $firm, [
        'operating_margin' => 0.10,
        'net_margin' => 0.10,
        'revenue_growth' => 0.0,
        'roa' => 0.10,
        'current_ratio' => 1.0,
        'bs_cash' => 1000000.0,
    ]);

    $score = cfxPostBidCompositeService()->scoreFirmPostBidComposite($course, $quarter, $firm);

    expect($score->score_inputs['postbid_source_engine_result_id'])->toBe($engineResult->id);
    expectCfxPostBidCompositeClose($score->score_inputs['operational_metrics']['operating_margin'], 0.10);
    expectCfxPostBidCompositeClose($score->score_inputs['operational_components']['net_margin_score'], 50.0);
    expectCfxPostBidCompositeClose($score->score_inputs['operational_components']['current_ratio_score'], 50.0);
    expectCfxPostBidCompositeClose($score->score_inputs['postbid_weights']['operational_weight'], 0.60);
});

it('rerunning updates existing row without duplicating', function () {
    [$course, $quarter, $firm] = cfxPostBidCompositeFixture();
    $result = cfxPostBidCompositeEngineResult($quarter, $firm, ['revenue_growth' => 0.0]);
    $first = cfxPostBidCompositeService()->scoreFirmPostBidComposite($course, $quarter, $firm);
    $result->forceFill(['results' => cfxPostBidCompositePayload(['revenue_growth' => 0.20])])->save();
    $second = cfxPostBidCompositeService()->scoreFirmPostBidComposite($course, $quarter, $firm);

    expect($second->id)->toBe($first->id)
        ->and(CfxPostBidScore::query()->count())->toBe(1);
    expectCfxPostBidCompositeClose($second->score_inputs['operational_components']['revenue_growth_score'], 100.0);
});

it('scoreAllPostBidCompositesForQuarter scores multiple firms', function () {
    [$course, $quarter, $firmA] = cfxPostBidCompositeFixture();
    $firmB = cfxPostBidCompositeFirm($course, 2, 'Beacon Systems');
    cfxPostBidCompositeEngineResult($quarter, $firmA);
    cfxPostBidCompositeEngineResult($quarter, $firmB, ['operating_margin' => 0.10]);

    $scores = cfxPostBidCompositeService()->scoreAllPostBidCompositesForQuarter($course, $quarter);

    expect($scores)->toHaveCount(2)
        ->and($scores->pluck('firm_id')->all())->toBe([$firmA->id, $firmB->id])
        ->and(CfxPostBidScore::query()->count())->toBe(2);
});

it('non CFX course is rejected', function () {
    [$course, $quarter, $firm] = cfxPostBidCompositeFixture(cfxPostBidCompositeCfScenario());

    expect(fn () => cfxPostBidCompositeService()->scoreFirmPostBidComposite($course, $quarter, $firm))
        ->toThrow(InvalidArgumentException::class, 'CFX Post-Bid scoring is available only for CFX courses.');
});

it('non Post-Bid quarter is rejected', function () {
    [$course, $quarter, $firm] = cfxPostBidCompositeFixture(quarterNumber: 10);

    expect(fn () => cfxPostBidCompositeService()->scoreFirmPostBidComposite($course, $quarter, $firm))
        ->toThrow(InvalidArgumentException::class, 'CFX Post-Bid scoring is available only for Post-Bid quarters.');
});

it('Post-Bid quarter is accepted', function () {
    [$course, $quarter, $firm] = cfxPostBidCompositeFixture();
    cfxPostBidCompositeEngineResult($quarter, $firm);

    $score = cfxPostBidCompositeService()->scoreFirmPostBidComposite($course, $quarter, $firm);

    expect($score)->toBeInstanceOf(CfxPostBidScore::class);
});

it('existing capital structure score is preserved', function () {
    [$course, $quarter, $firm] = cfxPostBidCompositeFixture();
    cfxPostBidCompositeEngineResult($quarter, $firm);
    CfxPostBidScore::query()->create([
        'course_id' => $course->id,
        'course_quarter_id' => $quarter->id,
        'firm_id' => $firm->id,
        'capital_structure_score' => 37.5,
        'current_ratio_score' => 12.5,
    ]);

    $score = cfxPostBidCompositeService()->scoreFirmPostBidComposite($course, $quarter, $firm);

    expectCfxPostBidCompositeClose($score->capital_structure_score, 37.5);
    expectCfxPostBidCompositeClose($score->current_ratio_score, 12.5);
});

it('extracts operational metrics from persisted EngineResult payload aliases', function () {
    $metrics = cfxPostBidCompositeService()->extractOperationalMetrics([
        'operating_income' => 100.0,
        'cf_net_income' => 50.0,
        'net_revenue' => 500.0,
        'revenue_growth' => 0.10,
        'bs_cash' => 100.0,
        'bs_ar' => 50.0,
        'bs_inventory' => 50.0,
        'bs_prepaid' => 0.0,
        'bs_ap' => 100.0,
        'bs_ppe_gross' => 250.0,
        'bs_accum_depr' => 50.0,
    ]);

    expectCfxPostBidCompositeClose($metrics['operating_margin'], 0.20);
    expectCfxPostBidCompositeClose($metrics['net_margin'], 0.10);
    expectCfxPostBidCompositeClose($metrics['revenue_growth'], 0.10);
    expectCfxPostBidCompositeClose($metrics['roa'], 0.125);
    expectCfxPostBidCompositeClose($metrics['current_ratio'], 2.0);
});
