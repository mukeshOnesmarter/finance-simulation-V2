<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmComparison;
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

function firmComparisonUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function firmComparisonScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function firmComparisonCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => firmComparisonScenario()->id,
        'name' => 'Comparison Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function firmComparisonAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function firmComparisonQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function firmComparisonFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function firmComparisonPayloadForFeature(array $overrides = []): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), $overrides);
}

function firmComparisonEngineResult(CourseQuarter $quarter, Firm $firm, array $results): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => $results,
            'generated_at' => now()->subDay()->setTime(9, 30),
        ]);
}

function firmComparisonSetup(string $facultyRole = 'primary'): array
{
    $faculty = firmComparisonUser(RoleName::FACULTY);
    $course = firmComparisonCourse();
    $quarter = firmComparisonQuarter($course);
    $highFirm = firmComparisonFirm($course, 1, 'High Net Firm');
    $missingFirm = firmComparisonFirm($course, 2, 'Missing Firm');
    $invalidFirm = firmComparisonFirm($course, 3, 'Invalid Firm');
    $lowFirm = firmComparisonFirm($course, 4, 'Low Net Firm');

    firmComparisonAssignFaculty($course, $faculty, $facultyRole);

    $highResult = firmComparisonEngineResult($quarter, $highFirm, firmComparisonPayloadForFeature([
        'is_p1_rev' => 2000.0,
        'is_p2_rev' => 500.0,
        'is_returns' => 100.0,
        'is_rebates' => 50.0,
        'is_raw_mat' => 300.0,
        'is_labor' => 100.0,
        'is_overhead' => 150.0,
        'is_end_inv' => 50.0,
        'is_marketing' => 100.0,
        'is_admin' => 100.0,
        'is_interest' => 25.0,
        'is_tax' => 75.0,
        'bs_cash' => 1200.0,
        'n5_balance' => 400.0,
        'n5_cov_curr' => 3.25,
        'n5_cov_de' => 0.45,
        'cf_net_income' => 1550.0,
        'cf_depr' => 50.0,
        'cf_ar_chg' => 25.0,
        'cf_ap_chg' => 10.0,
    ]));

    $invalidResult = firmComparisonEngineResult($quarter, $invalidFirm, ['is_p1_rev' => 50.0]);

    $lowResult = firmComparisonEngineResult($quarter, $lowFirm, firmComparisonPayloadForFeature([
        'is_p1_rev' => 500.0,
        'is_admin' => 100.0,
        'is_tax' => 50.0,
        'bs_cash' => 250.0,
        'n5_balance' => 100.0,
        'cf_net_income' => 100.0,
    ]));

    return compact('faculty', 'course', 'quarter', 'highFirm', 'missingFirm', 'invalidFirm', 'lowFirm', 'highResult', 'invalidResult', 'lowResult');
}

it('allows assigned faculty and co-faculty to view the comparison dashboard', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = firmComparisonSetup($role);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Comparison Course')
        ->assertSee('Q1')
        ->assertSee('Comparison metrics');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = firmComparisonUser($role);
    ['course' => $course, 'quarter' => $quarter] = firmComparisonSetup();

    $this->actingAs($user)
        ->get(route('faculty.courses.quarters.firm-comparison', [$course, $quarter]))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('denies a quarter from another course', function () {
    $faculty = firmComparisonUser(RoleName::FACULTY);
    $course = firmComparisonCourse();
    $otherCourse = firmComparisonCourse();
    $otherQuarter = firmComparisonQuarter($otherCourse);
    firmComparisonAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $otherQuarter])
        ->assertForbidden();
});

it('shows a safe unavailable state for non closed quarters', function () {
    $faculty = firmComparisonUser(RoleName::FACULTY);
    $course = firmComparisonCourse();
    $quarter = firmComparisonQuarter($course, CourseQuarterState::OPEN);
    firmComparisonAssignFaculty($course, $faculty);
    firmComparisonFirm($course, 1, 'Open Firm');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Firm comparison is not available until the quarter is closed.')
        ->assertDontSee('Comparison metrics');
});

it('lists firms with complete missing and invalid statuses and computed metrics', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = firmComparisonSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('High Net Firm')
        ->assertSee('Low Net Firm')
        ->assertSee('Missing Firm')
        ->assertSee('Invalid Firm')
        ->assertSee('Complete')
        ->assertSee('Missing')
        ->assertSee('Invalid field count')
        ->assertSee('2,350.00')
        ->assertSee('1,850.00')
        ->assertSee('78.72%')
        ->assertSee('1,650.00')
        ->assertSee('1,550.00')
        ->assertSee('1,585.00')
        ->assertSee('1,200.00')
        ->assertSee('400.00')
        ->assertSee('3.25')
        ->assertSee('0.45');
});

it('sorts firms by net income descending', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = firmComparisonSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSeeInOrder(['High Net Firm', 'Low Net Firm', 'Invalid Firm', 'Missing Firm']);
});

it('links to firm results and statements only when an EngineResult exists', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'highFirm' => $highFirm, 'missingFirm' => $missingFirm] = firmComparisonSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.notes', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.result', [$course, $quarter, $highFirm]), false)
        ->assertDontSee(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $missingFirm]), false)
        ->assertDontSee(route('faculty.courses.quarters.firms.result', [$course, $quarter, $missingFirm]), false);
});

it('does not run ManufacturingCFEngine or mutate EngineResult rows when viewing comparison', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'highResult' => $highResult] = firmComparisonSetup();
    $originalPayload = $highResult->results;
    $originalGeneratedAt = $highResult->generated_at;
    $originalCount = EngineResult::query()->count();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Comparison metrics');

    $highResult->refresh();

    expect(EngineResult::query()->count())->toBe($originalCount)
        ->and($highResult->results)->toBe($originalPayload)
        ->and($highResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue();
});

it('links from quarter results verification for closed quarters only', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $closedQuarter] = firmComparisonSetup();
    $openQuarter = firmComparisonQuarter($course, CourseQuarterState::OPEN, 2);

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $closedQuarter])
        ->assertSee('Compare firms')
        ->assertSee(route('faculty.courses.quarters.firm-comparison', [$course, $closedQuarter]), false);

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $openQuarter])
        ->assertDontSee('Compare firms')
        ->assertDontSee(route('faculty.courses.quarters.firm-comparison', [$course, $openQuarter]), false);
});

it('adds no student comparison print export or certification routes', function () {
    expect(Route::has('faculty.courses.quarters.firm-comparison'))->toBeTrue()
        ->and(Route::has('student.results.firm-comparison'))->toBeFalse()
        ->and(Route::has('student.results.comparison'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firm-comparison.print'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firm-comparison.export'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firm-comparison.certification'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.certification'))->toBeFalse()
        ->and(Route::has('student.results.certification'))->toBeFalse();
});
