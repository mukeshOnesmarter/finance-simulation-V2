<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmIncomeStatement;
use App\Livewire\Faculty\Courses\QuarterFirmResult;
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
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function facultyIncomeStatementUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyIncomeStatementScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyIncomeStatementCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyIncomeStatementScenario()->id,
        'name' => 'Income Statement Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function facultyIncomeStatementAssign(Course $course, User $faculty, string $role = 'primary'): void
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

function facultyIncomeStatementQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function facultyIncomeStatementFirm(Course $course, int $firmNumber = 1, string $name = 'Income Firm'): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function facultyIncomeStatementPayload(): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), [
        'is_p1_rev' => 1000.0,
        'is_p2_rev' => 500.0,
        'is_returns' => 100.0,
        'is_rebates' => 50.0,
        'is_raw_mat' => 300.0,
        'is_labor' => 200.0,
        'is_overhead' => 100.0,
        'is_end_inv' => 80.0,
        'is_lifo_adj' => 20.0,
        'is_carry' => 10.0,
        'is_marketing' => 40.0,
        'is_freight' => 30.0,
        'is_sl_penalties' => 20.0,
        'is_excise' => 10.0,
        'is_inspection' => 5.0,
        'is_admin' => 60.0,
        'is_warranty' => 15.0,
        'is_interest' => 25.0,
        'is_other' => 35.0,
        'is_tax' => 100.0,
        'bs_cash' => 999999.0,
    ]);
}

function facultyIncomeStatementResult(CourseQuarter $quarter, Firm $firm, ?User $generatedBy = null): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => facultyIncomeStatementPayload(),
            'generated_at' => now()->subDay()->setTime(9, 15),
            'generated_by_user_id' => $generatedBy?->id,
        ]);
}

function facultyIncomeStatementSetup(string $role = 'primary'): array
{
    $faculty = facultyIncomeStatementUser(RoleName::FACULTY);
    $course = facultyIncomeStatementCourse();
    $quarter = facultyIncomeStatementQuarter($course);
    $firm = facultyIncomeStatementFirm($course);
    $engineResult = facultyIncomeStatementResult($quarter, $firm);
    facultyIncomeStatementAssign($course, $faculty, $role);

    return compact('faculty', 'course', 'quarter', 'firm', 'engineResult');
}

it('allows assigned faculty and co-faculty to view income statements', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyIncomeStatementSetup($role);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmIncomeStatement::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertOk()
        ->assertSee('Income Statement Course')
        ->assertSee('Q1')
        ->assertSee('Income Firm')
        ->assertSee(now()->subDay()->setTime(9, 15)->format('Y-m-d H:i'))
        ->assertSee('Net Income')
        ->assertSee('460.00');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = facultyIncomeStatementUser($role);
    ['course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyIncomeStatementSetup();

    $this->actingAs($user)
        ->get(route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $firm]))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('denies wrong course quarter and firm combinations', function (string $mismatch) {
    $faculty = facultyIncomeStatementUser(RoleName::FACULTY);
    $course = facultyIncomeStatementCourse();
    $quarter = facultyIncomeStatementQuarter($course);
    $firm = facultyIncomeStatementFirm($course);
    facultyIncomeStatementAssign($course, $faculty);

    $otherCourse = facultyIncomeStatementCourse();
    $otherQuarter = facultyIncomeStatementQuarter($otherCourse);
    $otherFirm = facultyIncomeStatementFirm($otherCourse);

    $params = $mismatch === 'quarter'
        ? ['course' => $course, 'quarter' => $otherQuarter, 'firm' => $firm]
        : ['course' => $course, 'quarter' => $quarter, 'firm' => $otherFirm];

    Livewire::actingAs($faculty)
        ->test(QuarterFirmIncomeStatement::class, $params)
        ->assertForbidden();
})->with(['quarter', 'firm']);

it('shows safe unavailable states for non-closed quarters and missing results', function () {
    $faculty = facultyIncomeStatementUser(RoleName::FACULTY);
    $course = facultyIncomeStatementCourse();
    $openQuarter = facultyIncomeStatementQuarter($course, CourseQuarterState::OPEN);
    $closedQuarter = facultyIncomeStatementQuarter($course, CourseQuarterState::CLOSED, 2);
    $firm = facultyIncomeStatementFirm($course);
    facultyIncomeStatementAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmIncomeStatement::class, ['course' => $course, 'quarter' => $openQuarter, 'firm' => $firm])
        ->assertSee('Income Statement is not available until the quarter is closed.')
        ->assertDontSee('Net Income');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmIncomeStatement::class, ['course' => $course, 'quarter' => $closedQuarter, 'firm' => $firm])
        ->assertSee('Income Statement is not available for this firm yet.')
        ->assertDontSee('Net Income');
});

it('renders income statement line items without raw json keys', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyIncomeStatementSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmIncomeStatement::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Product 1 Revenue')
        ->assertSee('1,000.00')
        ->assertSee('Gross Revenue')
        ->assertSee('1,500.00')
        ->assertSee('Net Revenue')
        ->assertSee('1,350.00')
        ->assertSee('Total COGS')
        ->assertSee('550.00')
        ->assertSee('Gross Profit')
        ->assertSee('800.00')
        ->assertSee('Total Operating Expenses')
        ->assertSee('180.00')
        ->assertSee('Operating Income')
        ->assertSee('620.00')
        ->assertSee('Pre-Tax Income')
        ->assertSee('560.00')
        ->assertSee('Net Income')
        ->assertSee('460.00')
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('bs_cash')
        ->assertDontSee('999,999.00');
});

it('does not run ManufacturingCFEngine when viewing income statements', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyIncomeStatementSetup();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterFirmIncomeStatement::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Net Income');
});

it('does not create or modify engine result rows when viewing income statements', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'engineResult' => $engineResult] = facultyIncomeStatementSetup();
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;

    Livewire::actingAs($faculty)
        ->test(QuarterFirmIncomeStatement::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Net Income');

    $engineResult->refresh();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($engineResult->results)->toBe($originalPayload)
        ->and($engineResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue();
});

it('links to income statement from the raw result detail page', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyIncomeStatementSetup();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]))
        ->assertOk()
        ->assertSee('View Income Statement')
        ->assertSee(route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $firm]), false);
});
