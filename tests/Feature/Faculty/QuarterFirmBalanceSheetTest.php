<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmBalanceSheet;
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

function facultyBalanceSheetUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyBalanceSheetScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyBalanceSheetCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyBalanceSheetScenario()->id,
        'name' => 'Balance Sheet Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function facultyBalanceSheetAssign(Course $course, User $faculty, string $role = 'primary'): void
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

function facultyBalanceSheetQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function facultyBalanceSheetFirm(Course $course, int $firmNumber = 1, string $name = 'Balance Firm'): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function facultyBalanceSheetPayload(): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), [
        'bs_cash' => 100.0,
        'bs_ar' => 200.0,
        'bs_inventory' => 300.0,
        'bs_prepaid' => 40.0,
        'bs_ppe_gross' => 1000.0,
        'bs_accum_depr' => 250.0,
        'bs_rou' => 120.0,
        'bs_tech_net' => 80.0,
        'bs_ap' => 90.0,
        'bs_wages' => 30.0,
        'bs_mkt' => 20.0,
        'bs_warranty_res' => 10.0,
        'bs_sl_accrual' => 5.0,
        'bs_excise' => 15.0,
        'bs_curr_ltd' => 50.0,
        'bs_def_rev' => 25.0,
        'bs_ltd' => 400.0,
        'bs_lease' => 100.0,
        'bs_dtl' => 60.0,
        'bs_common' => 500.0,
        'bs_retained' => 200.0,
        'bs_curr_ni' => 80.0,
        'is_p1_rev' => 999999.0,
    ]);
}

function facultyBalanceSheetResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => facultyBalanceSheetPayload(),
            'generated_at' => now()->subDay()->setTime(9, 15),
        ]);
}

function facultyBalanceSheetSetup(string $role = 'primary'): array
{
    $faculty = facultyBalanceSheetUser(RoleName::FACULTY);
    $course = facultyBalanceSheetCourse();
    $quarter = facultyBalanceSheetQuarter($course);
    $firm = facultyBalanceSheetFirm($course);
    $engineResult = facultyBalanceSheetResult($quarter, $firm);
    facultyBalanceSheetAssign($course, $faculty, $role);

    return compact('faculty', 'course', 'quarter', 'firm', 'engineResult');
}

it('allows assigned faculty and co-faculty to view balance sheets', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyBalanceSheetSetup($role);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmBalanceSheet::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertOk()
        ->assertSee('Balance Sheet Course')
        ->assertSee('Q1')
        ->assertSee('Balance Firm')
        ->assertSee(now()->subDay()->setTime(9, 15)->format('Y-m-d H:i'))
        ->assertSee('Total Assets')
        ->assertSee('1,590.00');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = facultyBalanceSheetUser($role);
    ['course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyBalanceSheetSetup();

    $this->actingAs($user)
        ->get(route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $firm]))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('denies wrong course quarter and firm combinations', function (string $mismatch) {
    $faculty = facultyBalanceSheetUser(RoleName::FACULTY);
    $course = facultyBalanceSheetCourse();
    $quarter = facultyBalanceSheetQuarter($course);
    $firm = facultyBalanceSheetFirm($course);
    facultyBalanceSheetAssign($course, $faculty);

    $otherCourse = facultyBalanceSheetCourse();
    $otherQuarter = facultyBalanceSheetQuarter($otherCourse);
    $otherFirm = facultyBalanceSheetFirm($otherCourse);

    $params = $mismatch === 'quarter'
        ? ['course' => $course, 'quarter' => $otherQuarter, 'firm' => $firm]
        : ['course' => $course, 'quarter' => $quarter, 'firm' => $otherFirm];

    Livewire::actingAs($faculty)
        ->test(QuarterFirmBalanceSheet::class, $params)
        ->assertForbidden();
})->with(['quarter', 'firm']);

it('shows safe unavailable states for non-closed quarters and missing results', function () {
    $faculty = facultyBalanceSheetUser(RoleName::FACULTY);
    $course = facultyBalanceSheetCourse();
    $openQuarter = facultyBalanceSheetQuarter($course, CourseQuarterState::OPEN);
    $closedQuarter = facultyBalanceSheetQuarter($course, CourseQuarterState::CLOSED, 2);
    $firm = facultyBalanceSheetFirm($course);
    facultyBalanceSheetAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmBalanceSheet::class, ['course' => $course, 'quarter' => $openQuarter, 'firm' => $firm])
        ->assertSee('Balance Sheet is not available until the quarter is closed.')
        ->assertDontSee('Total Assets');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmBalanceSheet::class, ['course' => $course, 'quarter' => $closedQuarter, 'firm' => $firm])
        ->assertSee('Balance Sheet is not available for this firm yet.')
        ->assertDontSee('Total Assets');
});

it('renders balance sheet line items and balance difference without raw json keys', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyBalanceSheetSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmBalanceSheet::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Cash and Equivalents')
        ->assertSee('100.00')
        ->assertSee('Net PP&amp;E', false)
        ->assertSee('750.00')
        ->assertSee('Total Current Liabilities')
        ->assertSee('245.00')
        ->assertSee('Total Liabilities')
        ->assertSee('805.00')
        ->assertSee('Total Equity')
        ->assertSee('780.00')
        ->assertSee('Total Liabilities and Equity')
        ->assertSee('1,585.00')
        ->assertSee('Balance Difference')
        ->assertSee('5.00')
        ->assertDontSee('bs_cash')
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('999,999.00');
});

it('does not run ManufacturingCFEngine when viewing balance sheets', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyBalanceSheetSetup();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterFirmBalanceSheet::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Balance Difference');
});

it('does not create or modify engine result rows when viewing balance sheets', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'engineResult' => $engineResult] = facultyBalanceSheetSetup();
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;

    Livewire::actingAs($faculty)
        ->test(QuarterFirmBalanceSheet::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Balance Difference');

    $engineResult->refresh();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($engineResult->results)->toBe($originalPayload)
        ->and($engineResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue();
});

it('links to balance sheet from the raw result detail page', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyBalanceSheetSetup();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]))
        ->assertOk()
        ->assertSee('View Balance Sheet')
        ->assertSee(route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $firm]), false);
});
