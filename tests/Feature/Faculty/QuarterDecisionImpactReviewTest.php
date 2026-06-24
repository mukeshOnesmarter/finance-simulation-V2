<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterDecisionImpactReview;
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
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function quarterDecisionImpactUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function quarterDecisionImpactScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function quarterDecisionImpactCourse(string $name = 'Decision Impact Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => quarterDecisionImpactScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function quarterDecisionImpactAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function quarterDecisionImpactQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function quarterDecisionImpactFirm(Course $course, string $name, int $number): Firm
{
    return Firm::factory()->for($course)->create(['name' => $name, 'firm_number' => $number]);
}

function quarterDecisionImpactFeatureResults(array $overrides = []): array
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

function quarterDecisionImpactEngineResult(CourseQuarter $quarter, Firm $firm, array $results): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create(['results' => $results]);
}

function quarterDecisionImpactDecision(CourseQuarter $quarter, Firm $firm, string $category, array $decisions): FirmQuarterDecision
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

function quarterDecisionImpactAddCoreDecisions(CourseQuarter $quarter, Firm $firm): void
{
    foreach ([
        'pricing' => ['price_p1_r1' => 500, 'price_p2_r1' => 650],
        'production' => ['p1_production' => 1000, 'p2_production' => 500, 'shifts' => 2, 'postponed_flag' => 'YES'],
        'sourcing' => ['primary_supplier' => 'SUP005', 'secondary_supplier' => 'SUP002', 'primary_alloc' => 0.7],
        'quality' => ['inspection_level' => 'FULL'],
        'logistics' => ['logistics_mode' => 'AIR'],
        'marketing' => ['marketing_budget_pct' => 0.08],
        'notes_elections' => ['inv_method' => 'LIFO', 'sl_class' => 'Operating Expense', 'warranty_rate' => 0.02, 'depr_method' => 'Straight Line'],
    ] as $category => $decisions) {
        quarterDecisionImpactDecision($quarter, $firm, $category, $decisions);
    }
}

function quarterDecisionImpactSetup(CourseQuarterState $state = CourseQuarterState::CLOSED): array
{
    $faculty = quarterDecisionImpactUser(RoleName::FACULTY);
    $course = quarterDecisionImpactCourse();
    $quarter = quarterDecisionImpactQuarter($course, $state);
    $complete = quarterDecisionImpactFirm($course, 'Complete Impact', 1);
    $missingResult = quarterDecisionImpactFirm($course, 'Missing Result Impact', 2);
    $missingDecision = quarterDecisionImpactFirm($course, 'Missing Decision Impact', 3);
    quarterDecisionImpactAssignFaculty($course, $faculty);

    if ($state === CourseQuarterState::CLOSED) {
        quarterDecisionImpactAddCoreDecisions($quarter, $complete);
        quarterDecisionImpactAddCoreDecisions($quarter, $missingResult);
        quarterDecisionImpactEngineResult($quarter, $complete, quarterDecisionImpactFeatureResults());
        quarterDecisionImpactEngineResult($quarter, $missingDecision, quarterDecisionImpactFeatureResults());
    }

    return compact('faculty', 'course', 'quarter', 'complete', 'missingResult', 'missingDecision');
}

it('allows assigned faculty and co-faculty to view decision impact review', function (string $role) {
    $faculty = quarterDecisionImpactUser(RoleName::FACULTY);
    $course = quarterDecisionImpactCourse();
    $quarter = quarterDecisionImpactQuarter($course);
    $firm = quarterDecisionImpactFirm($course, 'Assigned Impact', 1);
    quarterDecisionImpactAssignFaculty($course, $faculty, $role);
    quarterDecisionImpactAddCoreDecisions($quarter, $firm);
    quarterDecisionImpactEngineResult($quarter, $firm, quarterDecisionImpactFeatureResults());

    Livewire::actingAs($faculty)
        ->test(QuarterDecisionImpactReview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Rule-based teaching prompts')
        ->assertSee('Assigned Impact');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = quarterDecisionImpactUser($role);
    $course = quarterDecisionImpactCourse();
    $quarter = quarterDecisionImpactQuarter($course);

    Livewire::actingAs($user)
        ->test(QuarterDecisionImpactReview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('denies a quarter from another course', function () {
    $faculty = quarterDecisionImpactUser(RoleName::FACULTY);
    $course = quarterDecisionImpactCourse('Faculty Impact Course');
    $otherCourse = quarterDecisionImpactCourse('Other Impact Course');
    $otherQuarter = quarterDecisionImpactQuarter($otherCourse);
    quarterDecisionImpactAssignFaculty($course, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.decision-impact', [$course, $otherQuarter]))
        ->assertForbidden();
});

it('shows safe unavailable state for non-closed quarters', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterDecisionImpactSetup(CourseQuarterState::OPEN);

    Livewire::actingAs($faculty)
        ->test(QuarterDecisionImpactReview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Decision impact review is not available until the quarter is closed.')
        ->assertSee('Decision impact review uses persisted decisions and simulation results. It does not rerun the engine.');
});

it('shows summary cards firm rows and safe missing states', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterDecisionImpactSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterDecisionImpactReview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Stored Decisions')
        ->assertSee('Missing Results')
        ->assertSee('Missing Decisions')
        ->assertSee('Complete Impact')
        ->assertSee('Missing Result Impact')
        ->assertSee('Missing Decision Impact')
        ->assertSee('Missing result')
        ->assertSee('No stored decisions')
        ->assertSee('Decision summary')
        ->assertSee('Outcome summary');
});

it('renders deterministic rule based teaching prompts', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterDecisionImpactSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterDecisionImpactReview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Decision impact observations are rule-based teaching prompts, not AI-generated analysis or statistical causality.')
        ->assertSee('Air logistics selected; freight cost is visible in operating expenses.')
        ->assertSee('Full inspection selected; inspection cost is reflected in operating expenses.')
        ->assertSee('Warranty election contributes to warranty expense.')
        ->assertSee('Postponement election may affect excise duty and logistics timing.')
        ->assertSee('Primary supplier selection affects raw material cost and defect assumptions.')
        ->assertSee('Marketing budget election contributes to marketing expense.')
        ->assertSee('LIFO election affects inventory and COGS presentation.');
});

it('links from analytics overview firm ranking and quarter results pages', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterDecisionImpactSetup();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.analytics', [$course, $quarter]))
        ->assertOk()
        ->assertSee('Decision Impact Review');

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firm-rankings', [$course, $quarter]))
        ->assertOk()
        ->assertSee('Decision Impact Review');

    Livewire::actingAs($faculty)
        ->test(\App\Livewire\Faculty\Courses\QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Decision Impact Review');
});

it('shows links only when an EngineResult exists', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'missingResult' => $missingResult] = quarterDecisionImpactSetup();

    $response = Livewire::actingAs($faculty)
        ->test(QuarterDecisionImpactReview::class, ['course' => $course, 'quarter' => $quarter]);

    $response->assertSee('Complete Impact')
        ->assertSee('Financial Results')
        ->assertSee('Firm Rankings')
        ->assertSee('Analytics Overview');

    expect($response->html())->toContain('Missing Result Impact')
        ->and($response->html())->not->toContain(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $missingResult]));
});

it('does not run ManufacturingCFEngine or create or modify result or decision rows when viewed', function () {
    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('decision impact review must not run the engine');
        }
    });

    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterDecisionImpactSetup();
    $beforeResults = EngineResult::query()->pluck('results', 'id')->all();
    $beforeDecisions = FirmQuarterDecision::query()->pluck('decisions', 'id')->all();

    Livewire::actingAs($faculty)
        ->test(QuarterDecisionImpactReview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Rule-based teaching prompts');

    expect(EngineResult::query()->pluck('results', 'id')->all())->toBe($beforeResults)
        ->and(FirmQuarterDecision::query()->pluck('decisions', 'id')->all())->toBe($beforeDecisions);
});

it('does not add student analytics AI export or chart routes', function () {
    expect(Route::has('faculty.courses.quarters.decision-impact'))->toBeTrue()
        ->and(Route::has('student.analytics'))->toBeFalse()
        ->and(Route::has('student.results.decision-impact'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.decision-impact.export'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.decision-impact.ai'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.decision-impact.chart'))->toBeFalse();
});
