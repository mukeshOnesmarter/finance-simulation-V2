<?php

use App\Enums\CourseQuarterState;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\Analytics\FacultyFirmRankingBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function facultyFirmRankingBuild(CourseQuarter $quarter, $firms, $engineResults, string $metric = 'net_income'): array
{
    return app(FacultyFirmRankingBuilder::class)->build($quarter, $firms, $engineResults, $metric);
}

function facultyFirmRankingCourse(): Course
{
    return Course::factory()->create(['name' => 'Ranking Builder Course']);
}

function facultyFirmRankingQuarter(Course $course): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => CourseQuarterState::CLOSED,
        'closed_at' => now(),
    ]);
}

function facultyFirmRankingFirm(Course $course, string $name, int $number): Firm
{
    return Firm::factory()->for($course)->create(['name' => $name, 'firm_number' => $number]);
}

function facultyFirmRankingResults(array $overrides = []): array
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

function facultyFirmRankingEngineResult(CourseQuarter $quarter, Firm $firm, array $results): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create(['results' => $results]);
}

function facultyFirmRankingFixture(): array
{
    $course = facultyFirmRankingCourse();
    $quarter = facultyFirmRankingQuarter($course);
    $alpha = facultyFirmRankingFirm($course, 'Alpha', 1);
    $beta = facultyFirmRankingFirm($course, 'Beta', 2);
    $gamma = facultyFirmRankingFirm($course, 'Gamma', 3);
    $missing = facultyFirmRankingFirm($course, 'Missing', 4);
    $invalid = facultyFirmRankingFirm($course, 'Invalid', 5);
    $alphaResult = facultyFirmRankingEngineResult($quarter, $alpha, facultyFirmRankingResults([
        'is_p1_rev' => 500.0,
        'is_p2_rev' => 500.0,
        'bs_cash' => 1000.0,
        'n5_balance' => 250.0,
    ]));
    $betaResult = facultyFirmRankingEngineResult($quarter, $beta, facultyFirmRankingResults([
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
    $gammaResult = facultyFirmRankingEngineResult($quarter, $gamma, facultyFirmRankingResults([
        'is_p1_rev' => 800.0,
        'is_p2_rev' => 500.0,
        'bs_cash' => 3500.0,
        'n5_balance' => 100.0,
        'cf_net_income' => -100.0,
    ]));
    $invalidResult = facultyFirmRankingEngineResult($quarter, $invalid, ['is_p1_rev' => 100.0]);

    return compact('course', 'quarter', 'alpha', 'beta', 'gamma', 'missing', 'invalid', 'alphaResult', 'betaResult', 'gammaResult', 'invalidResult');
}

it('supports all listed metrics', function () {
    expect(FacultyFirmRankingBuilder::SUPPORTED_METRICS)->toHaveKeys([
        'net_income',
        'net_revenue',
        'gross_profit',
        'operating_income',
        'gross_margin',
        'operating_margin',
        'net_margin',
        'cash',
        'debt',
        'current_ratio',
        'debt_to_equity',
        'operating_cash_flow',
    ]);
});

it('ranks by net income descending by default', function () {
    $fixture = facultyFirmRankingFixture();
    $result = facultyFirmRankingBuild($fixture['quarter'], $fixture['course']->firms()->orderBy('firm_number')->get(), EngineResult::all(), 'net_income');

    expect($result['metric'])->toBe('net_income')
        ->and($result['rows'][0]['firm_name'])->toBe('Gamma')
        ->and($result['rows'][0]['rank'])->toBe(1)
        ->and($result['rows'][1]['firm_name'])->toBe('Alpha')
        ->and($result['rows'][1]['rank'])->toBe(2)
        ->and($result['rows'][2]['firm_name'])->toBe('Beta')
        ->and($result['rows'][2]['rank'])->toBe(3);
});

it('ranks by selected metrics', function (string $metric, string $expectedTopFirm) {
    $fixture = facultyFirmRankingFixture();
    $result = facultyFirmRankingBuild($fixture['quarter'], $fixture['course']->firms()->orderBy('firm_number')->get(), EngineResult::all(), $metric);

    expect($result['metric'])->toBe($metric)
        ->and($result['rows'][0]['firm_name'])->toBe($expectedTopFirm)
        ->and($result['rows'][0]['rank'])->toBe(1);
})->with([
    ['net_revenue', 'Beta'],
    ['operating_margin', 'Gamma'],
    ['cash', 'Gamma'],
    ['debt', 'Beta'],
]);

it('tie-breaks by firm name ascending', function () {
    $course = facultyFirmRankingCourse();
    $quarter = facultyFirmRankingQuarter($course);
    $zeta = facultyFirmRankingFirm($course, 'Zeta', 1);
    $alpha = facultyFirmRankingFirm($course, 'Alpha', 2);
    facultyFirmRankingEngineResult($quarter, $zeta, facultyFirmRankingResults());
    facultyFirmRankingEngineResult($quarter, $alpha, facultyFirmRankingResults());

    $result = facultyFirmRankingBuild($quarter, $course->firms()->orderBy('firm_number')->get(), EngineResult::all(), 'net_income');

    expect($result['rows'][0]['firm_name'])->toBe('Alpha')
        ->and($result['rows'][1]['firm_name'])->toBe('Zeta');
});

it('places missing and invalid rows after ranked rows with no rank', function () {
    $fixture = facultyFirmRankingFixture();
    $result = facultyFirmRankingBuild($fixture['quarter'], $fixture['course']->firms()->orderBy('firm_number')->get(), EngineResult::all(), 'net_income');
    $statuses = collect($result['rows'])->pluck('status')->all();

    expect(array_slice($statuses, 0, 3))->toBe(['Complete', 'Complete', 'Complete'])
        ->and(collect($result['rows'])->firstWhere('status', 'Invalid field count')['rank'])->toBeNull()
        ->and(collect($result['rows'])->firstWhere('status', 'Missing')['rank'])->toBeNull();
});

it('falls back to net income for unknown metrics', function () {
    $fixture = facultyFirmRankingFixture();
    $result = facultyFirmRankingBuild($fixture['quarter'], $fixture['course']->firms()->orderBy('firm_number')->get(), EngineResult::all(), 'mystery_metric');

    expect($result['metric'])->toBe('net_income')
        ->and($result['metric_label'])->toBe('Net Income');
});

it('handles zero net revenue and negative metric values safely', function () {
    $course = facultyFirmRankingCourse();
    $quarter = facultyFirmRankingQuarter($course);
    $negative = facultyFirmRankingFirm($course, 'Negative', 1);
    $zero = facultyFirmRankingFirm($course, 'Zero', 2);
    facultyFirmRankingEngineResult($quarter, $negative, facultyFirmRankingResults([
        'is_p1_rev' => -100.0,
        'is_p2_rev' => 0.0,
        'is_returns' => 0.0,
        'is_rebates' => 0.0,
    ]));
    facultyFirmRankingEngineResult($quarter, $zero, facultyFirmRankingResults([
        'is_p1_rev' => 0.0,
        'is_p2_rev' => 0.0,
        'is_returns' => 0.0,
        'is_rebates' => 0.0,
    ]));

    $result = facultyFirmRankingBuild($quarter, $course->firms()->orderBy('firm_number')->get(), EngineResult::all(), 'net_revenue');

    expect($result['rows'][0]['firm_name'])->toBe('Zero')
        ->and($result['rows'][0]['gross_margin'])->toBe(0.0)
        ->and($result['rows'][1]['firm_name'])->toBe('Negative');
});

it('computes summary counts', function () {
    $fixture = facultyFirmRankingFixture();
    $result = facultyFirmRankingBuild($fixture['quarter'], $fixture['course']->firms()->orderBy('firm_number')->get(), EngineResult::all(), 'net_income');

    expect($result['summary'])->toMatchArray([
        'firm_count' => 5,
        'ranked_count' => 3,
        'missing_count' => 1,
        'invalid_count' => 1,
    ]);
});

it('does not mutate engine results or run the engine', function () {
    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('firm ranking builder must not run the engine');
        }
    });

    $fixture = facultyFirmRankingFixture();
    $before = EngineResult::query()->pluck('results', 'id')->all();

    facultyFirmRankingBuild($fixture['quarter'], $fixture['course']->firms()->orderBy('firm_number')->get(), EngineResult::all(), 'net_income');

    expect(EngineResult::query()->pluck('results', 'id')->all())->toBe($before);
});
