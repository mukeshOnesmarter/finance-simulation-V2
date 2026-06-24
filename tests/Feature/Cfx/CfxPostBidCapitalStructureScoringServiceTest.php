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
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxPostBidScoringService(): CfxPostBidScoringService
{
    return app(CfxPostBidScoringService::class);
}

function cfxPostBidScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxPostBidCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', 'MANUFACTURING')
        ->firstOrFail();
}

function cfxPostBidCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxPostBidScenario())->create([
        'name' => 'CFX Post-Bid Scoring Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxPostBidQuarter(Course $course, int $quarterNumber = 11): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
    ]);
}

function cfxPostBidFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxPostBidEngineResult(CourseQuarter $quarter, Firm $firm, array $payload = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_merge(cfxPostBidEnginePayload(), $payload),
        ]);
}

function cfxPostBidEnginePayload(array $overrides = []): array
{
    return array_merge([
        'current_ratio' => 2.0,
        'debt_to_equity' => 0.5,
        'operating_income' => 10000000.0,
        'is_interest' => 1000000.0,
        'net_revenue' => 50000000.0,
        'bs_cash' => 10000000.0,
        'bs_curr_ltd' => 1000000.0,
        'bs_ltd' => 4000000.0,
        'bs_common' => 10000000.0,
        'bs_retained' => 0.0,
        'bs_curr_ni' => 0.0,
    ], $overrides);
}

function cfxPostBidFixture(?Scenario $scenario = null, int $quarterNumber = 11): array
{
    $course = cfxPostBidCourse($scenario);
    $quarter = cfxPostBidQuarter($course, $quarterNumber);
    $firm = cfxPostBidFirm($course, 1, 'Atlas Components');

    return [$course, $quarter, $firm];
}

function expectCfxPostBidClose(float|string|null $actual, float $expected, float $tolerance = 0.0001): void
{
    expect(abs((float) $actual - $expected))->toBeLessThan($tolerance);
}

it('current ratio 2 produces current ratio score 100', function () {
    expect(cfxPostBidScoringService()->normalizeCurrentRatio(2.0))->toBe(100.0);
});

it('current ratio 1 produces current ratio score 50', function () {
    expect(cfxPostBidScoringService()->normalizeCurrentRatio(1.0))->toBe(50.0);
});

it('debt to equity zero produces debt to equity score 100', function () {
    expect(cfxPostBidScoringService()->normalizeDebtToEquity(0.0))->toBe(100.0);
});

it('debt to equity two produces debt to equity score 0', function () {
    expect(cfxPostBidScoringService()->normalizeDebtToEquity(2.0))->toBe(0.0);
});

it('interest coverage ten produces interest coverage score 100', function () {
    expect(cfxPostBidScoringService()->normalizeInterestCoverage(10.0))->toBe(100.0);
});

it('interest coverage five produces interest coverage score 50', function () {
    expect(cfxPostBidScoringService()->normalizeInterestCoverage(5.0))->toBe(50.0);
});

it('zero interest expense with positive operating income produces interest coverage score 100', function () {
    $metrics = cfxPostBidScoringService()->extractCapitalStructureMetrics(cfxPostBidEnginePayload([
        'operating_income' => 1000000.0,
        'is_interest' => 0.0,
        'interest_coverage' => null,
        'n5_cov_interest' => null,
    ]));

    expectCfxPostBidClose($metrics['interest_coverage'], 10.0);
    expect(cfxPostBidScoringService()->normalizeInterestCoverage($metrics['interest_coverage']))->toBe(100.0);
});

it('negative operating income produces zero interest coverage score', function () {
    $metrics = cfxPostBidScoringService()->extractCapitalStructureMetrics(cfxPostBidEnginePayload([
        'operating_income' => -1000000.0,
        'is_interest' => 100000.0,
        'interest_coverage' => null,
        'n5_cov_interest' => null,
    ]));

    expect($metrics['interest_coverage'])->toBe(0.0);
    expect(cfxPostBidScoringService()->normalizeInterestCoverage($metrics['interest_coverage']))->toBe(0.0);
});

it('operating margin twenty percent produces operating margin score 100', function () {
    expect(cfxPostBidScoringService()->normalizeOperatingMargin(0.20))->toBe(100.0);
});

it('operating margin ten percent produces operating margin score 50', function () {
    expect(cfxPostBidScoringService()->normalizeOperatingMargin(0.10))->toBe(50.0);
});

it('cash coverage at two times minimum buffer produces cash coverage score 100', function () {
    expect(cfxPostBidScoringService()->normalizeCashCoverage(10000000.0, 5000000.0))->toBe(100.0);
});

it('cash coverage at one times minimum buffer produces cash coverage score 50', function () {
    expect(cfxPostBidScoringService()->normalizeCashCoverage(5000000.0, 5000000.0))->toBe(50.0);
});

it('capital structure score averages the five component scores', function () {
    $score = cfxPostBidScoringService()->computeCapitalStructureScore([
        'current_ratio' => 1.0,
        'debt_to_equity' => 1.0,
        'interest_coverage' => 5.0,
        'operating_margin' => 0.10,
        'cash' => 1000000.0,
    ]);

    expectCfxPostBidClose($score['capital_structure_score'], 50.0);
});

it('non CFX course is rejected', function () {
    [$course, $quarter, $firm] = cfxPostBidFixture(cfxPostBidCfScenario());

    expect(fn () => cfxPostBidScoringService()->scoreFirmCapitalStructure($course, $quarter, $firm))
        ->toThrow(InvalidArgumentException::class, 'CFX Post-Bid scoring is available only for CFX courses.');
});

it('non Post-Bid quarter is rejected', function () {
    [$course, , $firm] = cfxPostBidFixture(quarterNumber: 10);
    $quarter = $course->quarters()->firstOrFail();

    expect(fn () => cfxPostBidScoringService()->scoreFirmCapitalStructure($course, $quarter, $firm))
        ->toThrow(InvalidArgumentException::class, 'CFX Post-Bid scoring is available only for Post-Bid quarters.');
});

it('Post-Bid quarter is accepted', function () {
    [$course, $quarter, $firm] = cfxPostBidFixture();
    cfxPostBidEngineResult($quarter, $firm);

    $score = cfxPostBidScoringService()->scoreFirmCapitalStructure($course, $quarter, $firm);

    expect($score)->toBeInstanceOf(CfxPostBidScore::class);
});

it('scoreFirmCapitalStructure persists a CfxPostBidScore row', function () {
    [$course, $quarter, $firm] = cfxPostBidFixture();
    cfxPostBidEngineResult($quarter, $firm);

    $score = cfxPostBidScoringService()->scoreFirmCapitalStructure($course, $quarter, $firm);

    expect($score->course_id)->toBe($course->id)
        ->and($score->courseQuarter->id)->toBe($quarter->id)
        ->and($score->firm->id)->toBe($firm->id)
        ->and($score->operational_score)->toBeNull()
        ->and($score->composite_score)->toBeNull();
});

it('rerunning scoreFirmCapitalStructure updates existing row without duplicating', function () {
    [$course, $quarter, $firm] = cfxPostBidFixture();
    $result = cfxPostBidEngineResult($quarter, $firm, ['current_ratio' => 1.0]);
    $first = cfxPostBidScoringService()->scoreFirmCapitalStructure($course, $quarter, $firm);
    $result->forceFill(['results' => cfxPostBidEnginePayload(['current_ratio' => 2.0])])->save();
    $second = cfxPostBidScoringService()->scoreFirmCapitalStructure($course, $quarter, $firm);

    expect($second->id)->toBe($first->id)
        ->and(CfxPostBidScore::query()->count())->toBe(1);
    expectCfxPostBidClose($second->current_ratio_score, 100.0);
});

it('scoreAllFirmsForQuarter scores multiple firms', function () {
    [$course, $quarter, $firmA] = cfxPostBidFixture();
    $firmB = cfxPostBidFirm($course, 2, 'Beacon Systems');
    cfxPostBidEngineResult($quarter, $firmA);
    cfxPostBidEngineResult($quarter, $firmB, ['current_ratio' => 1.0]);

    $scores = cfxPostBidScoringService()->scoreAllFirmsForQuarter($course, $quarter);

    expect($scores)->toHaveCount(2)
        ->and($scores->pluck('firm_id')->all())->toBe([$firmA->id, $firmB->id])
        ->and(CfxPostBidScore::query()->count())->toBe(2);
});

it('missing EngineResult produces safe zero score behavior', function () {
    [$course, $quarter, $firm] = cfxPostBidFixture();

    $score = cfxPostBidScoringService()->scoreFirmCapitalStructure($course, $quarter, $firm);

    expectCfxPostBidClose($score->capital_structure_score, 20.0);
    expectCfxPostBidClose($score->current_ratio_score, 0.0);
    expectCfxPostBidClose($score->interest_coverage_score, 0.0);
    expectCfxPostBidClose($score->cash_coverage_score, 0.0);
    expectCfxPostBidClose($score->debt_to_equity_score, 100.0);
    expect($score->score_inputs['missing_engine_result'])->toBeTrue();
});

it('score inputs JSON contains source metrics and component scores', function () {
    [$course, $quarter, $firm] = cfxPostBidFixture();
    $engineResult = cfxPostBidEngineResult($quarter, $firm, [
        'current_ratio' => 1.0,
        'debt_to_equity' => 1.0,
        'interest_coverage' => 5.0,
        'operating_margin' => 0.10,
        'bs_cash' => 1000000.0,
    ]);

    $score = cfxPostBidScoringService()->scoreFirmCapitalStructure($course, $quarter, $firm);

    expect($score->score_inputs['source_engine_result_id'])->toBe($engineResult->id);
    expectCfxPostBidClose($score->score_inputs['metrics']['current_ratio'], 1.0);
    expectCfxPostBidClose($score->score_inputs['components']['current_ratio_score'], 50.0);
    expectCfxPostBidClose($score->score_inputs['components']['cash_coverage_score'], 50.0);
});

it('derives current ratio and debt to equity from persisted balance sheet fields', function () {
    $metrics = cfxPostBidScoringService()->extractCapitalStructureMetrics([
        'bs_cash' => 100.0,
        'bs_ar' => 50.0,
        'bs_inventory' => 50.0,
        'bs_prepaid' => 0.0,
        'bs_ap' => 30.0,
        'bs_wages' => 30.0,
        'bs_curr_ltd' => 40.0,
        'bs_ltd' => 60.0,
        'bs_common' => 100.0,
        'bs_retained' => 50.0,
        'bs_curr_ni' => 50.0,
    ]);

    expectCfxPostBidClose($metrics['current_ratio'], 2.0);
    expectCfxPostBidClose($metrics['debt_to_equity'], 0.5);
});
