<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterAnalyticsOverview;
use App\Livewire\Faculty\Courses\QuarterResults;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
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

function quarterAnalyticsUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function quarterAnalyticsScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function quarterAnalyticsCourse(string $name = 'Analytics Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => quarterAnalyticsScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function quarterAnalyticsAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function quarterAnalyticsQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function quarterAnalyticsFirm(Course $course, string $name, int $number): Firm
{
    return Firm::factory()->for($course)->create([
        'name' => $name,
        'firm_number' => $number,
    ]);
}

function quarterAnalyticsResults(array $overrides = []): array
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
    ], $overrides);
}

function quarterAnalyticsEngineResult(CourseQuarter $quarter, Firm $firm, array $results): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create(['results' => $results]);
}

function quarterAnalyticsSetup(CourseQuarterState $state = CourseQuarterState::CLOSED): array
{
    $faculty = quarterAnalyticsUser(RoleName::FACULTY);
    $course = quarterAnalyticsCourse();
    $quarter = quarterAnalyticsQuarter($course, $state);
    $alpha = quarterAnalyticsFirm($course, 'Alpha Analytics', 1);
    $beta = quarterAnalyticsFirm($course, 'Beta Analytics', 2);
    $missing = quarterAnalyticsFirm($course, 'Missing Analytics', 3);

    quarterAnalyticsAssignFaculty($course, $faculty);

    if ($state === CourseQuarterState::CLOSED) {
        quarterAnalyticsEngineResult($quarter, $alpha, quarterAnalyticsResults());
        quarterAnalyticsEngineResult($quarter, $beta, ['is_p1_rev' => 10.0]);
    }

    return compact('faculty', 'course', 'quarter', 'alpha', 'beta', 'missing');
}

it('allows assigned faculty and co-faculty to view analytics overview', function (string $role) {
    $faculty = quarterAnalyticsUser(RoleName::FACULTY);
    $course = quarterAnalyticsCourse();
    $quarter = quarterAnalyticsQuarter($course);
    $firm = quarterAnalyticsFirm($course, 'Assigned Analytics', 1);
    quarterAnalyticsAssignFaculty($course, $faculty, $role);
    quarterAnalyticsEngineResult($quarter, $firm, quarterAnalyticsResults());

    Livewire::actingAs($faculty)
        ->test(QuarterAnalyticsOverview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Firm analytics')
        ->assertSee('Assigned Analytics')
        ->assertSee('Complete Results');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = quarterAnalyticsUser($role);
    $course = quarterAnalyticsCourse();
    $quarter = quarterAnalyticsQuarter($course);

    Livewire::actingAs($user)
        ->test(QuarterAnalyticsOverview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('denies a quarter from another course', function () {
    $faculty = quarterAnalyticsUser(RoleName::FACULTY);
    $course = quarterAnalyticsCourse('Faculty Analytics Course');
    $otherCourse = quarterAnalyticsCourse('Other Analytics Course');
    $otherQuarter = quarterAnalyticsQuarter($otherCourse);
    quarterAnalyticsAssignFaculty($course, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.analytics', [$course, $otherQuarter]))
        ->assertForbidden();
});

it('shows safe unavailable state for non-closed quarters', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterAnalyticsSetup(CourseQuarterState::OPEN);

    Livewire::actingAs($faculty)
        ->test(QuarterAnalyticsOverview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Analytics are not available until the quarter is closed.')
        ->assertSee('Analytics are based on persisted simulation results and do not rerun the engine.');
});

it('renders summary cards top performers aggregates firm statuses and result links', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterAnalyticsSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterAnalyticsOverview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Firms')
        ->assertSee('Complete Results')
        ->assertSee('Missing Results')
        ->assertSee('Invalid Results')
        ->assertSee('Top Net Income')
        ->assertSee('Top Net Revenue')
        ->assertSee('Aggregate metrics')
        ->assertSee('Alpha Analytics')
        ->assertSee('Beta Analytics')
        ->assertSee('Missing Analytics')
        ->assertSee('Complete')
        ->assertSee('Invalid field count')
        ->assertSee('Missing')
        ->assertSee('Financial Results')
        ->assertSee('Firm Comparison')
        ->assertSee('Income Statement')
        ->assertSee('Balance Sheet')
        ->assertSee('Cash Flow')
        ->assertSee('Notes');
});

it('only shows firm links when an EngineResult exists', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'missing' => $missing] = quarterAnalyticsSetup();

    $response = Livewire::actingAs($faculty)
        ->test(QuarterAnalyticsOverview::class, ['course' => $course, 'quarter' => $quarter]);

    $response->assertSee('Missing Analytics');
    expect($response->html())->toContain('faculty-analytics-firm-'.$missing->id)
        ->and($response->html())->toContain('Not available');
});

it('links to analytics overview from quarter results for closed quarters only', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterAnalyticsSetup();
    $openQuarter = quarterAnalyticsQuarter($course, CourseQuarterState::OPEN, 2);

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Analytics Overview');

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $openQuarter])
        ->assertDontSee('Analytics Overview');
});

it('does not run ManufacturingCFEngine or create or modify EngineResult rows when viewed', function () {
    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('analytics overview must not run the engine');
        }
    });

    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterAnalyticsSetup();
    $before = EngineResult::query()->pluck('results', 'id')->all();

    Livewire::actingAs($faculty)
        ->test(QuarterAnalyticsOverview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Firm analytics');

    expect(EngineResult::query()->pluck('results', 'id')->all())->toBe($before);
});

it('does not add student analytics AI export or chart routes', function () {
    expect(Route::has('faculty.courses.quarters.analytics'))->toBeTrue()
        ->and(Route::has('student.analytics'))->toBeFalse()
        ->and(Route::has('student.results.analytics'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.analytics.export'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.analytics.ai'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.analytics.chart'))->toBeFalse();
});
