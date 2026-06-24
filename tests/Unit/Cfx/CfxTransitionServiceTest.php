<?php

use App\Enums\CourseQuarterState;
use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxScenarioConfigService;
use App\Services\Cfx\CfxTransitionService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

function cfxTransitionService(): CfxTransitionService
{
    return app(CfxTransitionService::class);
}

function cfxTransitionSeededScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);
    test()->seed(CfxManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxTransitionSeededCfScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxTransitionCourse(?Scenario $scenario = null): Course
{
    return Course::factory()
        ->forScenario($scenario ?? cfxTransitionSeededScenario())
        ->create();
}

function cfxTransitionQuarter(Course $course, int $quarterNumber, CourseQuarterState $state): CourseQuarter
{
    return CourseQuarter::factory()
        ->for($course)
        ->quarterNumber($quarterNumber)
        ->create([
            'state' => $state,
            'closed_at' => in_array($state, [
                CourseQuarterState::CLOSED,
                CourseQuarterState::CLOSED_DECISIONS,
                CourseQuarterState::CLOSED_PROCESSING,
                CourseQuarterState::CLOSED_RELEASED,
            ], true) ? now() : null,
        ]);
}

function cfxTransitionFirmReady(CourseQuarter $quarter, ?Firm $firm = null): Firm
{
    $firm ??= Firm::factory()->for($quarter->course)->create();

    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->submitted()
        ->create(['category' => 'forecasting']);

    return $firm;
}

it('defaults an existing CF course to no disclosure', function () {
    $course = cfxTransitionCourse(cfxTransitionSeededCfScenario());

    expect(cfxTransitionService()->hasBuildDisclosureOccurred($course))->toBeFalse()
        ->and(cfxTransitionService()->getBuildDisclosureTimestamp($course))->toBeNull();
});

it('defaults a seeded CFX course to no disclosure', function () {
    $course = cfxTransitionCourse();

    expect(cfxTransitionService()->hasBuildDisclosureOccurred($course))->toBeFalse()
        ->and(cfxTransitionService()->getBuildDisclosureTimestamp($course))->toBeNull();
});

it('sets build disclosure state to true when triggered', function () {
    $course = cfxTransitionCourse();

    expect(cfxTransitionService()->triggerBuildDisclosure($course))->toBeTrue()
        ->and(cfxTransitionService()->hasBuildDisclosureOccurred($course->refresh()))->toBeTrue();
});

it('records a build disclosure timestamp when triggered', function () {
    $course = cfxTransitionCourse();

    cfxTransitionService()->triggerBuildDisclosure($course);

    expect(cfxTransitionService()->getBuildDisclosureTimestamp($course->refresh()))->not->toBeNull();
});

it('is idempotent and does not change timestamp on a second trigger', function () {
    $course = cfxTransitionCourse();
    $actor = User::factory()->create();

    expect(cfxTransitionService()->triggerBuildDisclosure($course, $actor))->toBeTrue();

    $timestamp = cfxTransitionService()->getBuildDisclosureTimestamp($course->refresh())?->toISOString();

    $this->travel(5)->minutes();

    expect(cfxTransitionService()->triggerBuildDisclosure($course->refresh()))->toBeFalse()
        ->and(cfxTransitionService()->getBuildDisclosureTimestamp($course->refresh())?->toISOString())->toBe($timestamp)
        ->and(data_get($course->industry_config, 'cfx_state.build_disclosure_triggered_by_user_id'))->toBe($actor->id);
});

it('persists build disclosure state across model reload', function () {
    $course = cfxTransitionCourse();

    cfxTransitionService()->triggerBuildDisclosure($course);

    $reloaded = Course::findOrFail($course->id);

    expect(cfxTransitionService()->hasBuildDisclosureOccurred($reloaded))->toBeTrue();
});

it('is not in adversarial disclosure state before disclosure', function () {
    expect(cfxTransitionService()->isInAdversarialDisclosureState(cfxTransitionCourse()))->toBeFalse();
});

it('is in adversarial disclosure state after disclosure', function () {
    $course = cfxTransitionCourse();
    cfxTransitionService()->triggerBuildDisclosure($course);

    expect(cfxTransitionService()->isInAdversarialDisclosureState($course->refresh()))->toBeTrue();
});

it('does not trigger build disclosure for non CFX courses', function () {
    $course = cfxTransitionCourse(cfxTransitionSeededCfScenario());
    $quarter = cfxTransitionQuarter($course, 6, CourseQuarterState::CLOSED);

    expect(cfxTransitionService()->shouldTriggerBuildDisclosure($course, $quarter))->toBeFalse();
});

it('does not trigger before the final build quarter', function () {
    $course = cfxTransitionCourse();
    $quarter = cfxTransitionQuarter($course, 5, CourseQuarterState::CLOSED);

    expect(cfxTransitionService()->shouldTriggerBuildDisclosure($course, $quarter))->toBeFalse();
});

it('triggers for the final build quarter when the closed state is satisfied', function () {
    $course = cfxTransitionCourse();
    $quarter = cfxTransitionQuarter($course, 6, CourseQuarterState::CLOSED);
    cfxTransitionFirmReady($quarter);

    expect(cfxTransitionService()->shouldTriggerBuildDisclosure($course, $quarter))->toBeTrue();
});

it('does not trigger for final build quarter until all active firms are ready', function () {
    $course = cfxTransitionCourse();
    $quarter = cfxTransitionQuarter($course, 6, CourseQuarterState::CLOSED);
    cfxTransitionFirmReady($quarter);
    Firm::factory()->for($course)->create(['firm_number' => 2]);

    expect(cfxTransitionService()->shouldTriggerBuildDisclosure($course, $quarter))->toBeFalse();
});

it('accepts a locked firm decision as closed build quarter readiness', function () {
    $course = cfxTransitionCourse();
    $quarter = cfxTransitionQuarter($course, 6, CourseQuarterState::CLOSED);
    $firm = Firm::factory()->for($course)->create();
    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => 'forecasting',
            'locked_at' => now(),
        ]);

    expect(cfxTransitionService()->shouldTriggerBuildDisclosure($course, $quarter))->toBeTrue();
});

it('does not trigger for an adversarial quarter', function () {
    $course = cfxTransitionCourse();
    $quarter = cfxTransitionQuarter($course, 7, CourseQuarterState::CLOSED);

    expect(cfxTransitionService()->shouldTriggerBuildDisclosure($course, $quarter))->toBeFalse();
});

it('uses custom phase config to detect quarter four as final build', function () {
    $scenario = Scenario::factory()->create();
    app(CfxScenarioConfigService::class)->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'build_phase_quarters' => 4,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 2,
    ]);

    $course = cfxTransitionCourse($scenario);
    $quarter = cfxTransitionQuarter($course, 4, CourseQuarterState::CLOSED);
    cfxTransitionFirmReady($quarter);

    expect(cfxTransitionService()->shouldTriggerBuildDisclosure($course, $quarter))->toBeTrue();
});

it('does not trigger when the final build quarter is still open', function () {
    $course = cfxTransitionCourse();
    $quarter = cfxTransitionQuarter($course, 6, CourseQuarterState::OPEN);

    expect(cfxTransitionService()->shouldTriggerBuildDisclosure($course, $quarter))->toBeFalse();
});
