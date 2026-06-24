<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmBalanceSheet;
use App\Livewire\Faculty\Courses\QuarterFirmCashFlowStatement;
use App\Livewire\Faculty\Courses\QuarterFirmFinancialResults;
use App\Livewire\Faculty\Courses\QuarterFirmIncomeStatement;
use App\Livewire\Faculty\Courses\QuarterFirmNotes;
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

function facultyResultsHubUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyResultsHubScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyResultsHubCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyResultsHubScenario()->id,
        'name' => 'Faculty Results Hub Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function facultyResultsHubAssign(Course $course, User $faculty, string $role = 'primary'): void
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

function facultyResultsHubQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function facultyResultsHubFirm(Course $course, int $firmNumber = 1, string $name = 'Hub Firm'): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function facultyResultsHubPayload(): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), [
        'is_p1_rev' => 1000.0,
        'bs_cash' => 500.0,
        'cf_net_income' => 50.0,
        'n5_balance' => 75.0,
    ]);
}

function facultyResultsHubResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => facultyResultsHubPayload(),
            'generated_at' => now()->subDay()->setTime(10, 30),
        ]);
}

function facultyResultsHubSetup(string $role = 'primary'): array
{
    $faculty = facultyResultsHubUser(RoleName::FACULTY);
    $course = facultyResultsHubCourse();
    $quarter = facultyResultsHubQuarter($course);
    $firm = facultyResultsHubFirm($course);
    $engineResult = facultyResultsHubResult($quarter, $firm);
    facultyResultsHubAssign($course, $faculty, $role);

    return compact('faculty', 'course', 'quarter', 'firm', 'engineResult');
}

it('allows assigned faculty and co-faculty to view the financial results hub', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyResultsHubSetup($role);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmFinancialResults::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertOk()
        ->assertSee('Faculty Results Hub Course')
        ->assertSee('Q1')
        ->assertSee('Hub Firm')
        ->assertSee('Available')
        ->assertSee('Income Statement')
        ->assertSee('Balance Sheet')
        ->assertSee('Cash Flow Statement')
        ->assertSee('Notes');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = facultyResultsHubUser($role);
    ['course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyResultsHubSetup();

    $this->actingAs($user)
        ->get(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firm]))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('denies wrong course quarter and firm combinations', function (string $mismatch) {
    $faculty = facultyResultsHubUser(RoleName::FACULTY);
    $course = facultyResultsHubCourse();
    $quarter = facultyResultsHubQuarter($course);
    $firm = facultyResultsHubFirm($course);
    facultyResultsHubAssign($course, $faculty);

    $otherCourse = facultyResultsHubCourse();
    $otherQuarter = facultyResultsHubQuarter($otherCourse);
    $otherFirm = facultyResultsHubFirm($otherCourse);

    $params = $mismatch === 'quarter'
        ? ['course' => $course, 'quarter' => $otherQuarter, 'firm' => $firm]
        : ['course' => $course, 'quarter' => $quarter, 'firm' => $otherFirm];

    Livewire::actingAs($faculty)
        ->test(QuarterFirmFinancialResults::class, $params)
        ->assertForbidden();
})->with(['quarter', 'firm']);

it('shows safe unavailable states for non-closed quarters and missing results', function () {
    $faculty = facultyResultsHubUser(RoleName::FACULTY);
    $course = facultyResultsHubCourse();
    $openQuarter = facultyResultsHubQuarter($course, CourseQuarterState::OPEN);
    $closedQuarter = facultyResultsHubQuarter($course, CourseQuarterState::CLOSED, 2);
    $firm = facultyResultsHubFirm($course);
    facultyResultsHubAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmFinancialResults::class, ['course' => $course, 'quarter' => $openQuarter, 'firm' => $firm])
        ->assertSee('Financial results are not available until the quarter is closed.');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmFinancialResults::class, ['course' => $course, 'quarter' => $closedQuarter, 'firm' => $firm])
        ->assertSee('Financial results are not available for this firm yet.')
        ->assertSee('Missing');
});

it('links to the hub from raw detail and quarter results verification for firms with results', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyResultsHubSetup();
    $missingFirm = facultyResultsHubFirm($course, 2, 'Missing Hub Firm');

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]))
        ->assertOk()
        ->assertSee('Financial Results')
        ->assertSee(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firm]), false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.results', [$course, $quarter]))
        ->assertOk()
        ->assertSee(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firm]), false)
        ->assertDontSee(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $missingFirm]), false);
});

it('renders statement navigation on existing faculty statement pages', function (string $component, string $activeText) {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyResultsHubSetup();

    Livewire::actingAs($faculty)
        ->test($component, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Financial Results Overview')
        ->assertSee('Income Statement')
        ->assertSee('Balance Sheet')
        ->assertSee('Cash Flow Statement')
        ->assertSee('Notes')
        ->assertSee($activeText);
})->with([
    [QuarterFirmIncomeStatement::class, 'Gross Revenue'],
    [QuarterFirmBalanceSheet::class, 'Total Assets'],
    [QuarterFirmCashFlowStatement::class, 'Cash Difference'],
    [QuarterFirmNotes::class, 'Note 6 - Commitments and Contingencies'],
]);

it('does not run ManufacturingCFEngine or mutate EngineResult rows when viewing the hub', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'engineResult' => $engineResult] = facultyResultsHubSetup();
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterFirmFinancialResults::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Financial Results');

    $engineResult->refresh();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($engineResult->results)->toBe($originalPayload)
        ->and($engineResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.certification'))->toBeFalse()
        ->and(Route::has('student.results.certification'))->toBeFalse();
});
