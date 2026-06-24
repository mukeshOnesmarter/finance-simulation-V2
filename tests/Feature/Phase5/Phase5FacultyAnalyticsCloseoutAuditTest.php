<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterAnalyticsOverview;
use App\Livewire\Faculty\Courses\QuarterDecisionImpactReview;
use App\Livewire\Faculty\Courses\QuarterFirmRanking;
use App\Livewire\Faculty\Courses\QuarterResults;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function task134AnalyticsUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function task134AnalyticsScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function task134AnalyticsCourse(string $name = 'Analytics Audit Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => task134AnalyticsScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function task134AnalyticsAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
{
    if ($role === 'primary') {
        $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();
    }

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => $role,
        'added_at' => now(),
    ]);
}

function task134AnalyticsQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function task134AnalyticsFirm(Course $course, string $name, int $number): Firm
{
    return Firm::factory()->for($course)->create(['name' => $name, 'firm_number' => $number]);
}

function task134AnalyticsResults(array $overrides = []): array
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
        'n5_cov_curr' => 2.0,
        'n5_cov_de' => 0.5,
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

function task134AnalyticsEngineResult(CourseQuarter $quarter, Firm $firm, array $results): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create(['results' => $results]);
}

function task134AnalyticsDecision(CourseQuarter $quarter, Firm $firm, string $category, array $decisions): FirmQuarterDecision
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

function task134AnalyticsAddDecisions(CourseQuarter $quarter, Firm $firm): void
{
    foreach ([
        'pricing' => ['price_p1_r1' => 500, 'price_p2_r1' => 650],
        'production' => ['p1_production' => 1000, 'p2_production' => 500, 'postponed_flag' => 'YES'],
        'sourcing' => ['primary_supplier' => 'SUP005'],
        'quality' => ['inspection_level' => 'FULL'],
        'logistics' => ['logistics_mode' => 'AIR'],
        'marketing' => ['marketing_budget_pct' => 0.08],
        'notes_elections' => ['inv_method' => 'LIFO', 'warranty_rate' => 0.02],
    ] as $category => $decisions) {
        task134AnalyticsDecision($quarter, $firm, $category, $decisions);
    }
}

function task134AnalyticsFixture(CourseQuarterState $state = CourseQuarterState::CLOSED): array
{
    $faculty = task134AnalyticsUser(RoleName::FACULTY);
    $course = task134AnalyticsCourse();
    $quarter = task134AnalyticsQuarter($course, $state);
    $complete = task134AnalyticsFirm($course, 'Complete Audit', 1);
    $missingResult = task134AnalyticsFirm($course, 'Missing Result Audit', 2);
    $invalid = task134AnalyticsFirm($course, 'Invalid Result Audit', 3);
    $missingDecision = task134AnalyticsFirm($course, 'Missing Decision Audit', 4);
    task134AnalyticsAssignFaculty($course, $faculty);

    if ($state === CourseQuarterState::CLOSED) {
        task134AnalyticsAddDecisions($quarter, $complete);
        task134AnalyticsAddDecisions($quarter, $missingResult);
        task134AnalyticsAddDecisions($quarter, $invalid);
        task134AnalyticsEngineResult($quarter, $complete, task134AnalyticsResults());
        task134AnalyticsEngineResult($quarter, $invalid, ['is_p1_rev' => 100.0]);
        task134AnalyticsEngineResult($quarter, $missingDecision, task134AnalyticsResults());
    }

    return compact('faculty', 'course', 'quarter', 'complete', 'missingResult', 'invalid', 'missingDecision');
}

function task134AnalyticsComponents(): array
{
    return [
        'overview' => QuarterAnalyticsOverview::class,
        'rankings' => QuarterFirmRanking::class,
        'decision impact' => QuarterDecisionImpactReview::class,
    ];
}

it('locks down approved analytics route inventory', function () {
    expect(Route::has('faculty.courses.quarters.analytics'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firm-rankings'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.decision-impact'))->toBeTrue()
        ->and(Route::has('student.analytics'))->toBeFalse()
        ->and(Route::has('student.results.analytics'))->toBeFalse()
        ->and(Route::has('student.results.firm-rankings'))->toBeFalse()
        ->and(Route::has('student.results.decision-impact'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.analytics.export'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.analytics.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.analytics.csv'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.analytics.excel'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.analytics.ai'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.analytics.grading'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.analytics.scoring'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firm-rankings.export'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.decision-impact.export'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.decision-impact.ai'))->toBeFalse();
});

it('enforces faculty access boundaries across all analytics pages', function (string $role) {
    $faculty = task134AnalyticsUser(RoleName::FACULTY);
    $course = task134AnalyticsCourse();
    $quarter = task134AnalyticsQuarter($course);
    task134AnalyticsAssignFaculty($course, $faculty, $role);

    foreach (task134AnalyticsComponents() as $component) {
        Livewire::actingAs($faculty)
            ->test($component, ['course' => $course, 'quarter' => $quarter])
            ->assertOk();
    }
})->with(['primary', 'co']);

it('denies unassigned faculty students admins other-course faculty and wrong-course quarters', function (RoleName $role) {
    $user = task134AnalyticsUser($role);
    $course = task134AnalyticsCourse();
    $quarter = task134AnalyticsQuarter($course);

    foreach (task134AnalyticsComponents() as $component) {
        Livewire::actingAs($user)
            ->test($component, ['course' => $course, 'quarter' => $quarter])
            ->assertForbidden();
    }
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('denies faculty assigned only to another course and route quarters from another course', function () {
    $faculty = task134AnalyticsUser(RoleName::FACULTY);
    $course = task134AnalyticsCourse('Audit Course');
    $assignedElsewhere = task134AnalyticsCourse('Assigned Elsewhere');
    $quarter = task134AnalyticsQuarter($course);
    $otherQuarter = task134AnalyticsQuarter($assignedElsewhere);
    task134AnalyticsAssignFaculty($assignedElsewhere, $faculty);

    foreach (task134AnalyticsComponents() as $component) {
        Livewire::actingAs($faculty)
            ->test($component, ['course' => $course, 'quarter' => $quarter])
            ->assertForbidden();
    }

    foreach ([
        'faculty.courses.quarters.analytics',
        'faculty.courses.quarters.firm-rankings',
        'faculty.courses.quarters.decision-impact',
    ] as $route) {
        $this->actingAs($faculty)
            ->get(route($route, [$course, $otherQuarter]))
            ->assertForbidden();
    }
});

it('shows safe unavailable states for non-closed quarters across analytics pages', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = task134AnalyticsFixture(CourseQuarterState::OPEN);

    Livewire::actingAs($faculty)
        ->test(QuarterAnalyticsOverview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Analytics are not available until the quarter is closed.');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmRanking::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Firm rankings are not available until the quarter is closed.');

    Livewire::actingAs($faculty)
        ->test(QuarterDecisionImpactReview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Decision impact review is not available until the quarter is closed.');
});

it('renders missing invalid and missing-decision safe states from persisted data', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = task134AnalyticsFixture();

    Livewire::actingAs($faculty)
        ->test(QuarterAnalyticsOverview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Complete Audit')
        ->assertSee('Missing Result Audit')
        ->assertSee('Invalid Result Audit')
        ->assertSee('Missing')
        ->assertSee('Invalid field count');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmRanking::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Complete Audit')
        ->assertSee('Missing Result Audit')
        ->assertSee('Invalid Result Audit')
        ->assertSee('Missing')
        ->assertSee('Invalid field count');

    Livewire::actingAs($faculty)
        ->test(QuarterDecisionImpactReview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Missing Result Audit')
        ->assertSee('Invalid Result Audit')
        ->assertSee('Missing Decision Audit')
        ->assertSee('Missing result')
        ->assertSee('Invalid result field count')
        ->assertSee('No stored decisions');
});

it('keeps analytics pages read-only and side-effect free', function () {
    Storage::fake('local');
    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('faculty analytics pages must not run the engine');
        }
    });

    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = task134AnalyticsFixture();
    $beforeResults = EngineResult::query()->pluck('results', 'id')->all();
    $beforeDecisions = FirmQuarterDecision::query()->pluck('decisions', 'id')->all();
    $beforeQuarterState = $quarter->fresh()->state;
    $beforeCertificates = Certificate::query()->count();

    foreach (task134AnalyticsComponents() as $component) {
        Livewire::actingAs($faculty)
            ->test($component, ['course' => $course, 'quarter' => $quarter])
            ->assertOk();
    }

    expect(EngineResult::query()->pluck('results', 'id')->all())->toBe($beforeResults)
        ->and(FirmQuarterDecision::query()->pluck('decisions', 'id')->all())->toBe($beforeDecisions)
        ->and($quarter->fresh()->state)->toBe($beforeQuarterState)
        ->and(Certificate::query()->count())->toBe($beforeCertificates)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('keeps analytics navigation faculty-only and consistent', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = task134AnalyticsFixture();

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Analytics Overview')
        ->assertSee('Firm Rankings')
        ->assertSee('Decision Impact Review');

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.analytics', [$course, $quarter]))
        ->assertOk()
        ->assertSee('Firm Rankings')
        ->assertSee('Decision Impact Review');

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firm-rankings', [$course, $quarter]))
        ->assertOk()
        ->assertSee('Analytics Overview')
        ->assertSee('Decision Impact Review');
});

it('does not expose AI export scoring or chart action labels on analytics pages', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = task134AnalyticsFixture();
    $blockedLabels = [
        'AI commentary',
        'Generate AI',
        'Export',
        'Download CSV',
        'Download Excel',
        'Download PDF',
        'Grade',
        'Rubric',
        'Composite score',
    ];

    foreach (task134AnalyticsComponents() as $component) {
        $response = Livewire::actingAs($faculty)
            ->test($component, ['course' => $course, 'quarter' => $quarter]);

        foreach ($blockedLabels as $label) {
            $response->assertDontSee($label);
        }
    }
});
