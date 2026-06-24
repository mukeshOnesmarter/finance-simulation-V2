<?php

use App\Enums\CourseQuarterState;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\Analytics\FacultyDecisionImpactBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function facultyDecisionImpactBuild(CourseQuarter $quarter, $firms, $decisions, $engineResults): array
{
    return app(FacultyDecisionImpactBuilder::class)->build($quarter, $firms, $decisions, $engineResults);
}

function facultyDecisionImpactCourse(): Course
{
    return Course::factory()->create(['name' => 'Decision Impact Course']);
}

function facultyDecisionImpactQuarter(Course $course): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => CourseQuarterState::CLOSED,
        'closed_at' => now(),
    ]);
}

function facultyDecisionImpactFirm(Course $course, string $name, int $number): Firm
{
    return Firm::factory()->for($course)->create(['name' => $name, 'firm_number' => $number]);
}

function facultyDecisionImpactResults(array $overrides = []): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), [
        'is_p1_rev' => 1000.0,
        'is_p2_rev' => 500.0,
        'is_returns' => 100.0,
        'is_rebates' => 50.0,
        'is_raw_mat' => 300.0,
        'is_labor' => 100.0,
        'is_overhead' => 100.0,
        'is_end_inv' => 50.0,
        'is_lifo_adj' => 10.0,
        'is_carry' => 5.0,
        'is_marketing' => 100.0,
        'is_freight' => 250.0,
        'is_sl_penalties' => 10.0,
        'is_excise' => 5.0,
        'is_inspection' => 75.0,
        'is_admin' => 60.0,
        'is_warranty' => 20.0,
        'is_interest' => 30.0,
        'is_other' => 10.0,
        'is_tax' => 100.0,
        'bs_cash' => 2000.0,
        'bs_inventory' => 300.0,
        'n5_balance' => 1000.0,
        'n3_lifo_chg' => 15.0,
        'cf_net_income' => 495.0,
        'cf_depr' => 50.0,
        'cf_rou' => 5.0,
        'cf_lifo' => 10.0,
        'cf_ar_chg' => 20.0,
        'cf_inv_chg' => 30.0,
        'cf_prepaid_chg' => 5.0,
        'cf_ap_chg' => 15.0,
        'cf_accrued_chg' => 10.0,
        'cf_warranty_chg' => 5.0,
        'cf_def_rev_chg' => 0.0,
        'cf_excise_chg' => 2.0,
    ], $overrides);
}

function facultyDecisionImpactEngineResult(CourseQuarter $quarter, Firm $firm, array $results): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create(['results' => $results]);
}

function facultyDecisionImpactDecision(CourseQuarter $quarter, Firm $firm, string $category, array $decisions): FirmQuarterDecision
{
    return FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => $category,
            'decisions' => $decisions,
            'submitted_at' => now(),
        ]);
}

function facultyDecisionImpactAddCoreDecisions(CourseQuarter $quarter, Firm $firm, array $overrides = []): void
{
    $defaults = array_merge([
        'pricing' => ['price_p1_r1' => 500, 'price_p2_r1' => 650],
        'production' => ['p1_production' => 1000, 'p2_production' => 500, 'shifts' => 2, 'postponed_flag' => 'YES'],
        'sourcing' => ['primary_supplier' => 'SUP005', 'secondary_supplier' => 'SUP002', 'primary_alloc' => 0.7],
        'quality' => ['inspection_level' => 'FULL'],
        'logistics' => ['logistics_mode' => 'AIR'],
        'marketing' => ['marketing_budget_pct' => 0.08],
        'notes_elections' => ['inv_method' => 'LIFO', 'sl_class' => 'Operating Expense', 'warranty_rate' => 0.02, 'depr_method' => 'Straight Line'],
    ], $overrides);

    foreach ($defaults as $category => $decisions) {
        facultyDecisionImpactDecision($quarter, $firm, $category, $decisions);
    }
}

it('computes summary counts and identifies missing data states', function () {
    $course = facultyDecisionImpactCourse();
    $quarter = facultyDecisionImpactQuarter($course);
    $complete = facultyDecisionImpactFirm($course, 'Complete Firm', 1);
    $missingResult = facultyDecisionImpactFirm($course, 'Missing Result Firm', 2);
    $missingDecision = facultyDecisionImpactFirm($course, 'Missing Decision Firm', 3);
    facultyDecisionImpactAddCoreDecisions($quarter, $complete);
    facultyDecisionImpactAddCoreDecisions($quarter, $missingResult);
    facultyDecisionImpactEngineResult($quarter, $complete, facultyDecisionImpactResults());
    facultyDecisionImpactEngineResult($quarter, $missingDecision, facultyDecisionImpactResults());

    $result = facultyDecisionImpactBuild($quarter, $course->firms, FirmQuarterDecision::all(), EngineResult::all());

    expect($result['summary'])->toMatchArray([
        'firm_count' => 3,
        'result_count' => 2,
        'decision_count' => 14,
        'missing_result_count' => 1,
        'missing_decision_count' => 1,
    ])
        ->and(collect($result['firm_rows'])->firstWhere('firm_name', 'Missing Result Firm')['status'])->toBe('Missing result')
        ->and(collect($result['firm_rows'])->firstWhere('firm_name', 'Missing Decision Firm')['decision_status'])->toBe('No stored decisions');
});

it('handles invalid result field count safely', function () {
    $course = facultyDecisionImpactCourse();
    $quarter = facultyDecisionImpactQuarter($course);
    $firm = facultyDecisionImpactFirm($course, 'Invalid Firm', 1);
    facultyDecisionImpactAddCoreDecisions($quarter, $firm);
    facultyDecisionImpactEngineResult($quarter, $firm, ['is_p1_rev' => 100.0]);

    $result = facultyDecisionImpactBuild($quarter, $course->firms, FirmQuarterDecision::all(), EngineResult::all());

    expect($result['firm_rows'][0]['status'])->toBe('Invalid result field count');
});

it('extracts decision summaries and computes outcome summaries', function () {
    $course = facultyDecisionImpactCourse();
    $quarter = facultyDecisionImpactQuarter($course);
    $firm = facultyDecisionImpactFirm($course, 'Summary Firm', 1);
    facultyDecisionImpactAddCoreDecisions($quarter, $firm);
    facultyDecisionImpactEngineResult($quarter, $firm, facultyDecisionImpactResults());

    $row = facultyDecisionImpactBuild($quarter, $course->firms, FirmQuarterDecision::all(), EngineResult::all())['firm_rows'][0];

    expect($row['core_decisions']['pricing']['price_p1_r1'])->toBe(500.0)
        ->and($row['core_decisions']['production']['p1_production'])->toBe(1000.0)
        ->and($row['core_decisions']['sourcing']['primary_supplier'])->toBe('SUP005')
        ->and($row['core_decisions']['quality']['inspection_level'])->toBe('FULL')
        ->and($row['core_decisions']['logistics']['logistics_mode'])->toBe('AIR')
        ->and($row['core_decisions']['notes_elections']['inventory_method'])->toBe('LIFO')
        ->and($row['outcomes']['net_revenue'])->toBe(1350.0)
        ->and($row['outcomes']['gross_profit'])->toBe(885.0)
        ->and($row['outcomes']['operating_income'])->toBe(365.0)
        ->and($row['outcomes']['net_income'])->toBe(225.0)
        ->and($row['outcomes']['operating_cash_flow'])->toBe(537.0);
});

it('produces deterministic rule based observations', function () {
    $course = facultyDecisionImpactCourse();
    $quarter = facultyDecisionImpactQuarter($course);
    $firm = facultyDecisionImpactFirm($course, 'Observation Firm', 1);
    facultyDecisionImpactAddCoreDecisions($quarter, $firm);
    facultyDecisionImpactEngineResult($quarter, $firm, facultyDecisionImpactResults());

    $observations = facultyDecisionImpactBuild($quarter, $course->firms, FirmQuarterDecision::all(), EngineResult::all())['firm_rows'][0]['impact_observations'];

    expect($observations)->toContain('Air logistics selected; freight cost is visible in operating expenses.')
        ->and($observations)->toContain('Full inspection selected; inspection cost is reflected in operating expenses.')
        ->and($observations)->toContain('Warranty election contributes to warranty expense.')
        ->and($observations)->toContain('Postponement election may affect excise duty and logistics timing.')
        ->and($observations)->toContain('Primary supplier selection affects raw material cost and defect assumptions.')
        ->and($observations)->toContain('Marketing budget election contributes to marketing expense.')
        ->and($observations)->toContain('LIFO election affects inventory and COGS presentation.');
});

it('does not mutate decisions or engine results or run the engine', function () {
    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('decision impact builder must not run the engine');
        }
    });

    $course = facultyDecisionImpactCourse();
    $quarter = facultyDecisionImpactQuarter($course);
    $firm = facultyDecisionImpactFirm($course, 'Stable Firm', 1);
    facultyDecisionImpactAddCoreDecisions($quarter, $firm);
    facultyDecisionImpactEngineResult($quarter, $firm, facultyDecisionImpactResults());
    $beforeDecisions = FirmQuarterDecision::query()->pluck('decisions', 'id')->all();
    $beforeResults = EngineResult::query()->pluck('results', 'id')->all();

    facultyDecisionImpactBuild($quarter, $course->firms, FirmQuarterDecision::all(), EngineResult::all());

    expect(FirmQuarterDecision::query()->pluck('decisions', 'id')->all())->toBe($beforeDecisions)
        ->and(EngineResult::query()->pluck('results', 'id')->all())->toBe($beforeResults);
});
