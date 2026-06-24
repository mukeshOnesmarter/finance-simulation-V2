<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Services\Cfx\CfxScenarioConfigService;
use App\Services\Cfx\CfxStatementViewerService;
use App\Services\Cfx\CfxTransitionService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxStatementViewerService(): CfxStatementViewerService
{
    return app(CfxStatementViewerService::class);
}

function cfxStatementViewerTransitionService(): CfxTransitionService
{
    return app(CfxTransitionService::class);
}

function cfxStatementViewerScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxStatementViewerCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxStatementViewerCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxStatementViewerScenario())->create([
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxStatementViewerFirm(Course $course, int $firmNumber, ?string $name = null): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name ?? "Firm {$firmNumber}",
    ]);
}

function cfxStatementViewerQuarter(Course $course, int $quarterNumber): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'closed_at' => now(),
    ]);
}

function cfxStatementViewerResult(CourseQuarter $quarter, Firm $firm, array $overrides = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_merge([
                'is_p1_rev' => 100.0,
                'is_p2_rev' => 50.0,
                'cf_net_income' => 20.0,
                'bs_cash' => 200.0,
                'n5_balance' => 75.0,
                'n5_cov_curr' => 1.5,
            ], $overrides),
        ]);
}

it('blocks rival statement viewing for non CFX courses', function () {
    $course = cfxStatementViewerCourse(cfxStatementViewerCfScenario());
    $viewerFirm = cfxStatementViewerFirm($course, 1);
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    expect(cfxStatementViewerService()->canViewRivalStatements($course))->toBeFalse()
        ->and(cfxStatementViewerService()->getRivalFirms($course, $viewerFirm))->toHaveCount(0);
});

it('blocks rival statement viewing for CFX courses before disclosure', function () {
    $course = cfxStatementViewerCourse();
    $viewerFirm = cfxStatementViewerFirm($course, 1);
    $targetFirm = cfxStatementViewerFirm($course, 2);
    $quarter = cfxStatementViewerQuarter($course, 1);
    cfxStatementViewerResult($quarter, $targetFirm);

    expect(cfxStatementViewerService()->canViewRivalStatements($course))->toBeFalse()
        ->and(cfxStatementViewerService()->getRivalFirms($course, $viewerFirm))->toHaveCount(0)
        ->and(cfxStatementViewerService()->getDisclosedResult($course, $viewerFirm, $targetFirm, $quarter))->toBeNull();
});

it('allows rival statement viewing for CFX courses after disclosure', function () {
    $course = cfxStatementViewerCourse();
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    expect(cfxStatementViewerService()->canViewRivalStatements($course->refresh()))->toBeTrue();
});

it('returns rivals from the same course while excluding the current firm and other courses', function () {
    $course = cfxStatementViewerCourse();
    $viewerFirm = cfxStatementViewerFirm($course, 1, 'Viewer');
    $rivalA = cfxStatementViewerFirm($course, 2, 'Rival A');
    $rivalB = cfxStatementViewerFirm($course, 3, 'Rival B');
    $otherCourse = cfxStatementViewerCourse();
    cfxStatementViewerFirm($otherCourse, 4, 'Other Course Firm');
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    $rivals = cfxStatementViewerService()->getRivalFirms($course->refresh(), $viewerFirm);

    expect($rivals->pluck('id')->all())->toBe([$rivalA->id, $rivalB->id])
        ->and($rivals->pluck('id'))->not->toContain($viewerFirm->id);
});

it('returns default disclosed build phase quarters only', function () {
    $course = cfxStatementViewerCourse();
    foreach (range(1, 7) as $quarterNumber) {
        cfxStatementViewerQuarter($course, $quarterNumber);
    }
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    expect(cfxStatementViewerService()->getDisclosedQuarters($course->refresh())->pluck('quarter_number')->all())
        ->toBe([1, 2, 3, 4, 5, 6]);
});

it('uses custom four four two config for disclosed quarters', function () {
    $scenario = cfxStatementViewerScenario();
    app(CfxScenarioConfigService::class)->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'build_phase_quarters' => 4,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 2,
    ]);
    $course = cfxStatementViewerCourse($scenario);
    foreach (range(1, 6) as $quarterNumber) {
        cfxStatementViewerQuarter($course, $quarterNumber);
    }
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    expect(cfxStatementViewerService()->getDisclosedQuarters($course->refresh())->pluck('quarter_number')->all())
        ->toBe([1, 2, 3, 4]);
});

it('returns an EngineResult for a target firm and disclosed build quarter', function () {
    $course = cfxStatementViewerCourse();
    $viewerFirm = cfxStatementViewerFirm($course, 1);
    $targetFirm = cfxStatementViewerFirm($course, 2);
    $quarter = cfxStatementViewerQuarter($course, 1);
    $result = cfxStatementViewerResult($quarter, $targetFirm, ['cf_net_income' => 123.0]);
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    expect(cfxStatementViewerService()->getDisclosedResult($course->refresh(), $viewerFirm, $targetFirm, $quarter)?->id)
        ->toBe($result->id);
});

it('returns null when the target EngineResult is missing', function () {
    $course = cfxStatementViewerCourse();
    $viewerFirm = cfxStatementViewerFirm($course, 1);
    $targetFirm = cfxStatementViewerFirm($course, 2);
    $quarter = cfxStatementViewerQuarter($course, 1);
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    expect(cfxStatementViewerService()->getDisclosedResult($course->refresh(), $viewerFirm, $targetFirm, $quarter))->toBeNull();
});

it('blocks result retrieval for target firms from another course', function () {
    $course = cfxStatementViewerCourse();
    $viewerFirm = cfxStatementViewerFirm($course, 1);
    $otherCourse = cfxStatementViewerCourse();
    $targetFirm = cfxStatementViewerFirm($otherCourse, 2);
    $quarter = cfxStatementViewerQuarter($course, 1);
    cfxStatementViewerResult($quarter, $targetFirm);
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    expect(cfxStatementViewerService()->getDisclosedResult($course->refresh(), $viewerFirm, $targetFirm, $quarter))->toBeNull();
});

it('blocks self firm result retrieval through the rival path', function () {
    $course = cfxStatementViewerCourse();
    $viewerFirm = cfxStatementViewerFirm($course, 1);
    $quarter = cfxStatementViewerQuarter($course, 1);
    cfxStatementViewerResult($quarter, $viewerFirm);
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    expect(cfxStatementViewerService()->getDisclosedResult($course->refresh(), $viewerFirm, $viewerFirm, $quarter))->toBeNull();
});

it('returns safe summary metrics from the latest disclosed EngineResult', function () {
    $course = cfxStatementViewerCourse();
    $viewerFirm = cfxStatementViewerFirm($course, 1, 'Viewer');
    $targetFirm = cfxStatementViewerFirm($course, 2, 'Rival');
    $quarterOne = cfxStatementViewerQuarter($course, 1);
    $quarterTwo = cfxStatementViewerQuarter($course, 2);
    cfxStatementViewerResult($quarterOne, $targetFirm, [
        'is_p1_rev' => 10.0,
        'is_p2_rev' => 5.0,
        'cf_net_income' => 2.0,
    ]);
    cfxStatementViewerResult($quarterTwo, $targetFirm, [
        'is_p1_rev' => 400.0,
        'is_p2_rev' => 100.0,
        'cf_net_income' => 80.0,
        'bs_cash' => 900.0,
        'n5_balance' => 300.0,
        'n5_cov_curr' => 2.25,
    ]);
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    expect(cfxStatementViewerService()->getRivalSummary($course->refresh(), $viewerFirm))->toBe([[
        'firm_id' => $targetFirm->id,
        'firm_name' => 'Rival',
        'latest_disclosed_quarter_number' => 2,
        'latest_disclosed_net_revenue' => 500.0,
        'latest_disclosed_net_income' => 80.0,
        'latest_disclosed_cash' => 900.0,
        'latest_disclosed_debt' => 300.0,
        'latest_disclosed_current_ratio' => 2.25,
        'result_available' => true,
    ]]);
});

it('returns safe missing summary state when a rival has no disclosed result', function () {
    $course = cfxStatementViewerCourse();
    $viewerFirm = cfxStatementViewerFirm($course, 1, 'Viewer');
    $targetFirm = cfxStatementViewerFirm($course, 2, 'Rival');
    cfxStatementViewerQuarter($course, 1);
    cfxStatementViewerTransitionService()->triggerBuildDisclosure($course);

    expect(cfxStatementViewerService()->getRivalSummary($course->refresh(), $viewerFirm))->toBe([[
        'firm_id' => $targetFirm->id,
        'firm_name' => 'Rival',
        'latest_disclosed_quarter_number' => null,
        'latest_disclosed_net_revenue' => null,
        'latest_disclosed_net_income' => null,
        'latest_disclosed_cash' => null,
        'latest_disclosed_debt' => null,
        'latest_disclosed_current_ratio' => null,
        'result_available' => false,
    ]]);
});
