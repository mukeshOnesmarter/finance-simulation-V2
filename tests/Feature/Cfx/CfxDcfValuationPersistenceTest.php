<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\IntrinsicValuation;
use App\Models\Product;
use App\Models\Scenario;
use App\Services\Cfx\CfxDcfValuationService;
use App\Services\Cfx\CfxScenarioConfigService;
use App\Services\Cfx\CfxTransitionService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxDcfPersistenceService(): CfxDcfValuationService
{
    return app(CfxDcfValuationService::class);
}

function cfxDcfPersistenceScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxDcfPersistenceCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxDcfPersistenceCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxDcfPersistenceScenario())->create([
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxDcfPersistenceFirm(Course $course, int $firmNumber, ?string $name = null): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name ?? "Firm {$firmNumber}",
    ]);
}

function cfxDcfPersistenceQuarter(Course $course, int $quarterNumber): CourseQuarter
{
    $existingQuarter = CourseQuarter::query()
        ->where('course_id', $course->id)
        ->where('quarter_number', $quarterNumber)
        ->first();

    if ($existingQuarter !== null) {
        return $existingQuarter;
    }

    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED_RELEASED,
        'closed_at' => now(),
        'released_at' => now(),
    ]);
}

function cfxDcfPersistenceResult(CourseQuarter $quarter, Firm $firm, float $operatingCashFlow): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => [
                'cf_net_income' => $operatingCashFlow,
                'cf_depr' => 0,
                'cf_rou' => 0,
                'cf_lifo' => 0,
                'cf_ar_chg' => 0,
                'cf_inv_chg' => 0,
                'cf_prepaid_chg' => 0,
                'cf_ap_chg' => 0,
                'cf_accrued_chg' => 0,
                'cf_warranty_chg' => 0,
                'cf_def_rev_chg' => 0,
                'cf_excise_chg' => 0,
            ],
        ]);
}

function cfxDcfPersistenceDisclose(Course $course): void
{
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);
}

function cfxDcfPersistenceSeedResults(Course $course, Firm $firm, array $cashFlows = [100.0, 110.0, 121.0]): array
{
    $results = [];

    foreach (array_values($cashFlows) as $index => $cashFlow) {
        $results[] = cfxDcfPersistenceResult(
            cfxDcfPersistenceQuarter($course, $index + 1),
            $firm,
            (float) $cashFlow,
        );
    }

    return $results;
}

it('creates the intrinsic valuations schema', function () {
    expect(Schema::hasTable('intrinsic_valuations'))->toBeTrue();

    foreach ([
        'id',
        'course_id',
        'target_firm_id',
        'baseline_value',
        'faculty_adjustment_amount',
        'faculty_adjustment_rationale',
        'adjusted_value',
        'dcf_inputs_snapshot',
        'computed_at',
        'adjusted_at',
        'adjusted_by_user_id',
        'created_at',
        'updated_at',
    ] as $column) {
        expect(Schema::hasColumn('intrinsic_valuations', $column))->toBeTrue();
    }
});

it('blocks baseline persistence for non CFX courses', function () {
    $course = cfxDcfPersistenceCourse(cfxDcfPersistenceCfScenario());
    $firm = cfxDcfPersistenceFirm($course, 1);

    expect(fn () => cfxDcfPersistenceService()->persistBaselineForFirm($course, $firm))
        ->toThrow(DomainException::class, 'CFX intrinsic valuation is available only for CFX courses.');
});

it('blocks baseline persistence before build disclosure', function () {
    $course = cfxDcfPersistenceCourse();
    $firm = cfxDcfPersistenceFirm($course, 1);

    expect(fn () => cfxDcfPersistenceService()->persistBaselineForFirm($course, $firm))
        ->toThrow(DomainException::class, 'CFX intrinsic valuation is available only after Build Phase disclosure.');
});

it('persists a baseline valuation for one disclosed CFX firm', function () {
    $course = cfxDcfPersistenceCourse();
    $firm = cfxDcfPersistenceFirm($course, 1);
    cfxDcfPersistenceSeedResults($course, $firm);
    cfxDcfPersistenceDisclose($course);

    $valuation = cfxDcfPersistenceService()->persistBaselineForFirm($course->refresh(), $firm);

    expect($valuation)->toBeInstanceOf(IntrinsicValuation::class)
        ->and($valuation->course_id)->toBe($course->id)
        ->and($valuation->target_firm_id)->toBe($firm->id)
        ->and((float) $valuation->baseline_value)->toBeGreaterThan(0)
        ->and((float) $valuation->adjusted_value)->toBe((float) $valuation->baseline_value)
        ->and((float) $valuation->faculty_adjustment_amount)->toBe(0.0)
        ->and($valuation->faculty_adjustment_rationale)->toBe('No adjustment')
        ->and($valuation->computed_at)->not->toBeNull();
});

it('persists transparent DCF input snapshot keys and source engine result ids', function () {
    $course = cfxDcfPersistenceCourse();
    $firm = cfxDcfPersistenceFirm($course, 1);
    $results = cfxDcfPersistenceSeedResults($course, $firm, [100.0, 110.0, 121.0]);
    cfxDcfPersistenceDisclose($course);

    $snapshot = cfxDcfPersistenceService()
        ->persistBaselineForFirm($course->refresh(), $firm)
        ->dcf_inputs_snapshot;

    expect($snapshot)->toHaveKeys([
        'historical_cash_flows',
        'quarterly_growth_rate',
        'projected_cash_flows',
        'annual_wacc',
        'quarterly_wacc',
        'terminal_growth_annual',
        'terminal_value',
        'projected_cash_flow_pv',
        'terminal_value_pv',
        'horizon_quarters',
        'source_engine_result_ids',
    ])
        ->and($snapshot['historical_cash_flows'])->toEqual([100.0, 110.0, 121.0])
        ->and($snapshot['source_engine_result_ids'])->toBe(collect($results)->pluck('id')->all());
});

it('rerunning the same firm updates the existing valuation row without duplicating', function () {
    $course = cfxDcfPersistenceCourse();
    $firm = cfxDcfPersistenceFirm($course, 1);
    cfxDcfPersistenceSeedResults($course, $firm, [100.0, 100.0, 100.0]);
    cfxDcfPersistenceDisclose($course);

    $first = cfxDcfPersistenceService()->persistBaselineForFirm($course->refresh(), $firm);
    $firstBaseline = (float) $first->baseline_value;
    cfxDcfPersistenceResult(cfxDcfPersistenceQuarter($course, 4), $firm, 250.0);
    $second = cfxDcfPersistenceService()->persistBaselineForFirm($course->refresh(), $firm);

    expect($second->id)->toBe($first->id)
        ->and(IntrinsicValuation::query()->count())->toBe(1)
        ->and((float) $second->baseline_value)->not->toBe($firstBaseline);
});

it('persists one baseline valuation per firm in a course', function () {
    $course = cfxDcfPersistenceCourse();
    $firmA = cfxDcfPersistenceFirm($course, 1);
    $firmB = cfxDcfPersistenceFirm($course, 2);
    $firmC = cfxDcfPersistenceFirm($course, 3);
    cfxDcfPersistenceSeedResults($course, $firmA, [100.0, 100.0, 100.0]);
    cfxDcfPersistenceSeedResults($course, $firmB, [50.0, 60.0, 70.0]);
    cfxDcfPersistenceDisclose($course);

    $valuations = cfxDcfPersistenceService()->computeAllBaselinesForCourse($course->refresh());

    expect($valuations)->toHaveCount(3)
        ->and($valuations->pluck('target_firm_id')->all())->toBe([$firmA->id, $firmB->id, $firmC->id])
        ->and(IntrinsicValuation::query()->where('course_id', $course->id)->count())->toBe(3);
});

it('uses safe zero baseline when a firm has no EngineResult rows', function () {
    $course = cfxDcfPersistenceCourse();
    $firm = cfxDcfPersistenceFirm($course, 1);
    cfxDcfPersistenceDisclose($course);

    $valuation = cfxDcfPersistenceService()->persistBaselineForFirm($course->refresh(), $firm);

    expect((float) $valuation->baseline_value)->toBe(0.0)
        ->and($valuation->dcf_inputs_snapshot['historical_cash_flows'])->toBe([])
        ->and($valuation->dcf_inputs_snapshot['source_engine_result_ids'])->toBe([]);
});

it('reads historical operating cash flows from persisted EngineResult payloads', function () {
    $course = cfxDcfPersistenceCourse();
    $firm = cfxDcfPersistenceFirm($course, 1);
    $quarter = cfxDcfPersistenceQuarter($course, 1);
    cfxDcfPersistenceResult($quarter, $firm, 123.0);
    cfxDcfPersistenceDisclose($course);

    $valuation = cfxDcfPersistenceService()->persistBaselineForFirm($course->refresh(), $firm);

    expect($valuation->dcf_inputs_snapshot['historical_cash_flows'])->toEqual([123.0]);
});

it('ignores post bid EngineResult rows when building the baseline snapshot', function () {
    $course = cfxDcfPersistenceCourse();
    $firm = cfxDcfPersistenceFirm($course, 1);
    cfxDcfPersistenceSeedResults($course, $firm, [100.0, 110.0, 121.0]);
    cfxDcfPersistenceResult(cfxDcfPersistenceQuarter($course, 11), $firm, 999.0);
    cfxDcfPersistenceDisclose($course);

    $valuation = cfxDcfPersistenceService()->persistBaselineForFirm($course->refresh(), $firm);

    expect($valuation->dcf_inputs_snapshot['historical_cash_flows'])->toEqual([100.0, 110.0, 121.0]);
});

it('uses custom scenario DCF config when persisting the baseline', function () {
    $scenario = cfxDcfPersistenceScenario();
    app(CfxScenarioConfigService::class)->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'dcf_projection_horizon_quarters' => 8,
        'dcf_wacc_annual' => 0.16,
        'dcf_terminal_growth_rate_annual' => 0.01,
    ]);
    $course = cfxDcfPersistenceCourse($scenario);
    $firm = cfxDcfPersistenceFirm($course, 1);
    cfxDcfPersistenceSeedResults($course, $firm, [100.0, 105.0, 110.0]);
    cfxDcfPersistenceDisclose($course);

    $valuation = cfxDcfPersistenceService()->persistBaselineForFirm($course->refresh(), $firm);

    expect($valuation->dcf_inputs_snapshot['horizon_quarters'])->toBe(8)
        ->and($valuation->dcf_inputs_snapshot['annual_wacc'])->toBe(0.16)
        ->and($valuation->dcf_inputs_snapshot['terminal_growth_annual'])->toBe(0.01);
});

it('rejects target firms from another course', function () {
    $course = cfxDcfPersistenceCourse();
    $otherCourse = cfxDcfPersistenceCourse();
    $firm = cfxDcfPersistenceFirm($otherCourse, 1);
    cfxDcfPersistenceDisclose($course);

    expect(fn () => cfxDcfPersistenceService()->persistBaselineForFirm($course->refresh(), $firm))
        ->toThrow(DomainException::class, 'CFX intrinsic valuation target firm must belong to the course.');
});
