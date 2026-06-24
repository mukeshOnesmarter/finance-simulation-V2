<?php

use App\Enums\CourseQuarterState;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\Analytics\FacultyAnalyticsOverviewBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function facultyAnalyticsOverviewBuilderBuild(CourseQuarter $quarter, $firms, $engineResults): array
{
    return app(FacultyAnalyticsOverviewBuilder::class)->build($quarter, $firms, $engineResults);
}

function facultyAnalyticsOverviewCourse(): Course
{
    return Course::factory()->create(['name' => 'Analytics Builder Course']);
}

function facultyAnalyticsOverviewQuarter(Course $course): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => CourseQuarterState::CLOSED,
        'closed_at' => now(),
    ]);
}

function facultyAnalyticsOverviewFirm(Course $course, string $name, int $number): Firm
{
    return Firm::factory()->for($course)->create([
        'name' => $name,
        'firm_number' => $number,
    ]);
}

function facultyAnalyticsOverviewResults(array $overrides = []): array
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
        'is_freight' => 50.0,
        'is_sl_penalties' => 10.0,
        'is_excise' => 5.0,
        'is_inspection' => 5.0,
        'is_admin' => 60.0,
        'is_warranty' => 20.0,
        'is_interest' => 30.0,
        'is_other' => 10.0,
        'is_tax' => 100.0,
        'bs_cash' => 2000.0,
        'n5_balance' => 1000.0,
        'n5_cov_curr' => 2.0,
        'n5_cov_de' => 0.5,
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

function facultyAnalyticsOverviewEngineResult(CourseQuarter $quarter, Firm $firm, array $results): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create(['results' => $results]);
}

it('computes summary counts and firm rows', function () {
    $course = facultyAnalyticsOverviewCourse();
    $quarter = facultyAnalyticsOverviewQuarter($course);
    $completeFirm = facultyAnalyticsOverviewFirm($course, 'Complete Firm', 1);
    $invalidFirm = facultyAnalyticsOverviewFirm($course, 'Invalid Firm', 2);
    $missingFirm = facultyAnalyticsOverviewFirm($course, 'Missing Firm', 3);
    $completeResult = facultyAnalyticsOverviewEngineResult($quarter, $completeFirm, facultyAnalyticsOverviewResults());
    $invalidResult = facultyAnalyticsOverviewEngineResult($quarter, $invalidFirm, ['is_p1_rev' => 100.0]);

    $analytics = facultyAnalyticsOverviewBuilderBuild($quarter, $course->firms()->orderBy('firm_number')->get(), collect([$completeResult, $invalidResult]));

    expect($analytics['summary'])->toMatchArray([
        'firm_count' => 3,
        'result_count' => 2,
        'missing_result_count' => 1,
        'invalid_result_count' => 1,
        'complete_result_count' => 1,
    ])
        ->and($analytics['firm_rows'])->toHaveCount(3)
        ->and(collect($analytics['firm_rows'])->firstWhere('firm_name', 'Complete Firm')['status'])->toBe('Complete')
        ->and(collect($analytics['firm_rows'])->firstWhere('firm_name', 'Invalid Firm')['status'])->toBe('Invalid field count')
        ->and(collect($analytics['firm_rows'])->firstWhere('firm_name', 'Missing Firm')['status'])->toBe('Missing');
});

it('computes top performers and aggregate metrics from complete rows', function () {
    $course = facultyAnalyticsOverviewCourse();
    $quarter = facultyAnalyticsOverviewQuarter($course);
    $alpha = facultyAnalyticsOverviewFirm($course, 'Alpha', 1);
    $beta = facultyAnalyticsOverviewFirm($course, 'Beta', 2);
    $alphaResult = facultyAnalyticsOverviewEngineResult($quarter, $alpha, facultyAnalyticsOverviewResults());
    $betaResult = facultyAnalyticsOverviewEngineResult($quarter, $beta, facultyAnalyticsOverviewResults([
        'is_p1_rev' => 2000.0,
        'is_p2_rev' => 1000.0,
        'is_returns' => 100.0,
        'is_rebates' => 100.0,
        'is_raw_mat' => 900.0,
        'is_labor' => 400.0,
        'is_overhead' => 300.0,
        'is_end_inv' => 0.0,
        'is_lifo_adj' => 0.0,
        'is_carry' => 0.0,
        'is_marketing' => 500.0,
        'is_freight' => 150.0,
        'is_sl_penalties' => 50.0,
        'is_excise' => 50.0,
        'is_inspection' => 50.0,
        'is_admin' => 300.0,
        'is_warranty' => 100.0,
        'is_interest' => 100.0,
        'is_other' => 50.0,
        'is_tax' => 150.0,
        'bs_cash' => 1500.0,
        'n5_balance' => 3000.0,
        'n5_cov_curr' => 1.5,
        'n5_cov_de' => 2.0,
    ]));

    $analytics = facultyAnalyticsOverviewBuilderBuild($quarter, $course->firms()->orderBy('firm_number')->get(), collect([$alphaResult, $betaResult]));

    expect($analytics['top_performers']['top_net_income']['firm_name'])->toBe('Alpha')
        ->and($analytics['top_performers']['top_net_revenue']['firm_name'])->toBe('Beta')
        ->and($analytics['top_performers']['top_cash']['firm_name'])->toBe('Alpha')
        ->and($analytics['top_performers']['highest_debt']['firm_name'])->toBe('Beta')
        ->and($analytics['aggregates']['total_net_revenue'])->toBe(4150.0)
        ->and($analytics['aggregates']['total_cash'])->toBe(3500.0)
        ->and($analytics['firm_rows'][0]['firm_name'])->toBe('Alpha');
});

it('computes metrics and handles zero net revenue safely', function () {
    $course = facultyAnalyticsOverviewCourse();
    $quarter = facultyAnalyticsOverviewQuarter($course);
    $firm = facultyAnalyticsOverviewFirm($course, 'Zero Revenue Firm', 1);
    $result = facultyAnalyticsOverviewEngineResult($quarter, $firm, facultyAnalyticsOverviewResults([
        'is_p1_rev' => 0.0,
        'is_p2_rev' => 0.0,
        'is_returns' => 0.0,
        'is_rebates' => 0.0,
    ]));

    $analytics = facultyAnalyticsOverviewBuilderBuild($quarter, collect([$firm]), collect([$result]));
    $row = $analytics['firm_rows'][0];

    expect($row['net_revenue'])->toBe(0.0)
        ->and($row['gross_margin'])->toBe(0.0)
        ->and($row['operating_margin'])->toBe(0.0)
        ->and($row['net_margin'])->toBe(0.0)
        ->and($row['operating_cash_flow'])->toBe(537.0);
});

it('does not mutate engine results or run the engine', function () {
    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('analytics builder must not run the engine');
        }
    });

    $course = facultyAnalyticsOverviewCourse();
    $quarter = facultyAnalyticsOverviewQuarter($course);
    $firm = facultyAnalyticsOverviewFirm($course, 'Stable Firm', 1);
    $result = facultyAnalyticsOverviewEngineResult($quarter, $firm, facultyAnalyticsOverviewResults());
    $original = $result->fresh()->results;

    facultyAnalyticsOverviewBuilderBuild($quarter, collect([$firm]), collect([$result]));

    expect($result->fresh()->results)->toBe($original);
});
