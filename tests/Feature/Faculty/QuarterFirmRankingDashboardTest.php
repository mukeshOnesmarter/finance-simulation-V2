<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterAnalyticsOverview;
use App\Livewire\Faculty\Courses\QuarterFirmRanking;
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

function quarterFirmRankingUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function quarterFirmRankingScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function quarterFirmRankingCourse(string $name = 'Ranking Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => quarterFirmRankingScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function quarterFirmRankingAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function quarterFirmRankingQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function quarterFirmRankingFirm(Course $course, string $name, int $number): Firm
{
    return Firm::factory()->for($course)->create(['name' => $name, 'firm_number' => $number]);
}

function quarterFirmRankingResults(array $overrides = []): array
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

function quarterFirmRankingEngineResult(CourseQuarter $quarter, Firm $firm, array $results): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create(['results' => $results]);
}

function quarterFirmRankingSetup(CourseQuarterState $state = CourseQuarterState::CLOSED): array
{
    $faculty = quarterFirmRankingUser(RoleName::FACULTY);
    $course = quarterFirmRankingCourse();
    $quarter = quarterFirmRankingQuarter($course, $state);
    $alpha = quarterFirmRankingFirm($course, 'Alpha Rankings', 1);
    $beta = quarterFirmRankingFirm($course, 'Beta Rankings', 2);
    $missing = quarterFirmRankingFirm($course, 'Missing Rankings', 3);
    quarterFirmRankingAssignFaculty($course, $faculty);

    if ($state === CourseQuarterState::CLOSED) {
        quarterFirmRankingEngineResult($quarter, $alpha, quarterFirmRankingResults());
        quarterFirmRankingEngineResult($quarter, $beta, ['is_p1_rev' => 10.0]);
    }

    return compact('faculty', 'course', 'quarter', 'alpha', 'beta', 'missing');
}

it('allows assigned faculty and co-faculty to view firm rankings', function (string $role) {
    $faculty = quarterFirmRankingUser(RoleName::FACULTY);
    $course = quarterFirmRankingCourse();
    $quarter = quarterFirmRankingQuarter($course);
    $firm = quarterFirmRankingFirm($course, 'Assigned Rankings', 1);
    quarterFirmRankingAssignFaculty($course, $faculty, $role);
    quarterFirmRankingEngineResult($quarter, $firm, quarterFirmRankingResults());

    Livewire::actingAs($faculty)
        ->test(QuarterFirmRanking::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Ranking table')
        ->assertSee('Assigned Rankings')
        ->assertSee('Metric selector');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = quarterFirmRankingUser($role);
    $course = quarterFirmRankingCourse();
    $quarter = quarterFirmRankingQuarter($course);

    Livewire::actingAs($user)
        ->test(QuarterFirmRanking::class, ['course' => $course, 'quarter' => $quarter])
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('denies a quarter from another course', function () {
    $faculty = quarterFirmRankingUser(RoleName::FACULTY);
    $course = quarterFirmRankingCourse('Faculty Ranking Course');
    $otherCourse = quarterFirmRankingCourse('Other Ranking Course');
    $otherQuarter = quarterFirmRankingQuarter($otherCourse);
    quarterFirmRankingAssignFaculty($course, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firm-rankings', [$course, $otherQuarter]))
        ->assertForbidden();
});

it('shows safe unavailable state for non-closed quarters', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterFirmRankingSetup(CourseQuarterState::OPEN);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmRanking::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Firm rankings are not available until the quarter is closed.')
        ->assertSee('Rankings are based on persisted simulation results and do not rerun the engine.');
});

it('shows ranking table metric selector statuses and links', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterFirmRankingSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmRanking::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Metric selector')
        ->assertSee('Ranked Firms')
        ->assertSee('Missing Results')
        ->assertSee('Invalid Results')
        ->assertSee('Selected Metric Value')
        ->assertSee('Alpha Rankings')
        ->assertSee('Beta Rankings')
        ->assertSee('Missing Rankings')
        ->assertSee('Invalid field count')
        ->assertSee('Missing')
        ->assertSee('Financial Results')
        ->assertSee('Income Statement')
        ->assertSee('Balance Sheet')
        ->assertSee('Cash Flow')
        ->assertSee('Notes');
});

it('changing selected metric updates ranking', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'alpha' => $alpha] = quarterFirmRankingSetup();
    $cashLeader = quarterFirmRankingFirm($course, 'Cash Leader Rankings', 4);
    quarterFirmRankingEngineResult($quarter, $cashLeader, quarterFirmRankingResults(['bs_cash' => 5000.0, 'is_p1_rev' => 50.0]));

    Livewire::actingAs($faculty)
        ->test(QuarterFirmRanking::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Alpha Rankings')
        ->set('metric', 'cash')
        ->assertSet('metric', 'cash')
        ->assertSee('Cash Leader Rankings')
        ->assertSee('5,000.00');
});

it('shows firm links only when an EngineResult exists', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'missing' => $missing] = quarterFirmRankingSetup();

    $response = Livewire::actingAs($faculty)
        ->test(QuarterFirmRanking::class, ['course' => $course, 'quarter' => $quarter]);

    $response->assertSee('Missing Rankings');
    expect($response->html())->toContain('faculty-firm-ranking-'.$missing->id)
        ->and($response->html())->toContain('Not available');
});

it('links from analytics overview and quarter results for closed quarters', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterFirmRankingSetup();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.analytics', [$course, $quarter]))
        ->assertOk()
        ->assertSee('Firm Rankings');

    Livewire::actingAs($faculty)
        ->test(\App\Livewire\Faculty\Courses\QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Firm Rankings');
});

it('does not run ManufacturingCFEngine or create or modify EngineResult rows when viewed', function () {
    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('firm ranking dashboard must not run the engine');
        }
    });

    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterFirmRankingSetup();
    $before = EngineResult::query()->pluck('results', 'id')->all();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmRanking::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Ranking table');

    expect(EngineResult::query()->pluck('results', 'id')->all())->toBe($before);
});

it('does not add student analytics AI export or chart routes', function () {
    expect(Route::has('faculty.courses.quarters.firm-rankings'))->toBeTrue()
        ->and(Route::has('student.analytics'))->toBeFalse()
        ->and(Route::has('student.results.firm-rankings'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firm-rankings.export'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firm-rankings.ai'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firm-rankings.chart'))->toBeFalse();
});
