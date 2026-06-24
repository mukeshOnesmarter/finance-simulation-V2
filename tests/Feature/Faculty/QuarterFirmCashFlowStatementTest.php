<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmCashFlowStatement;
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

function facultyCashFlowUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyCashFlowScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyCashFlowCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyCashFlowScenario()->id,
        'name' => 'Cash Flow Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function facultyCashFlowAssign(Course $course, User $faculty, string $role = 'primary'): void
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

function facultyCashFlowQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function facultyCashFlowFirm(Course $course, int $firmNumber = 1, string $name = 'Cash Flow Firm'): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function facultyCashFlowPayload(): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), [
        'cf_net_income' => 500.0,
        'cf_depr' => 80.0,
        'cf_rou' => 10.0,
        'cf_lifo' => 5.0,
        'cf_ar_chg' => 40.0,
        'cf_inv_chg' => 30.0,
        'cf_prepaid_chg' => 20.0,
        'cf_ap_chg' => 25.0,
        'cf_accrued_chg' => 15.0,
        'cf_warranty_chg' => 10.0,
        'cf_def_rev_chg' => 8.0,
        'cf_excise_chg' => 7.0,
        'cf_capex_mfg' => 100.0,
        'cf_capex_tech' => 50.0,
        'cf_capex_dc' => 25.0,
        'cf_disposal' => 30.0,
        'cf_borrow_proc' => 200.0,
        'cf_borrow_repay' => 60.0,
        'cf_lease_pmt' => 20.0,
        'cf_equity' => 15.0,
        'cf_beg_cash' => 300.0,
        'bs_cash' => 825.0,
        'cf_cash_interest' => 22.0,
        'cf_cash_tax' => 55.0,
        'is_p1_rev' => 999999.0,
    ]);
}

function facultyCashFlowResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => facultyCashFlowPayload(),
            'generated_at' => now()->subDay()->setTime(9, 15),
        ]);
}

function facultyCashFlowSetup(string $role = 'primary'): array
{
    $faculty = facultyCashFlowUser(RoleName::FACULTY);
    $course = facultyCashFlowCourse();
    $quarter = facultyCashFlowQuarter($course);
    $firm = facultyCashFlowFirm($course);
    $engineResult = facultyCashFlowResult($quarter, $firm);
    facultyCashFlowAssign($course, $faculty, $role);

    return compact('faculty', 'course', 'quarter', 'firm', 'engineResult');
}

it('allows assigned faculty and co-faculty to view cash flow statements', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyCashFlowSetup($role);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmCashFlowStatement::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertOk()
        ->assertSee('Cash Flow Course')
        ->assertSee('Q1')
        ->assertSee('Cash Flow Firm')
        ->assertSee(now()->subDay()->setTime(9, 15)->format('Y-m-d H:i'))
        ->assertSee('Net Cash Provided by Operating Activities')
        ->assertSee('570.00');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = facultyCashFlowUser($role);
    ['course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyCashFlowSetup();

    $this->actingAs($user)
        ->get(route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $firm]))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('denies wrong course quarter and firm combinations', function (string $mismatch) {
    $faculty = facultyCashFlowUser(RoleName::FACULTY);
    $course = facultyCashFlowCourse();
    $quarter = facultyCashFlowQuarter($course);
    $firm = facultyCashFlowFirm($course);
    facultyCashFlowAssign($course, $faculty);

    $otherCourse = facultyCashFlowCourse();
    $otherQuarter = facultyCashFlowQuarter($otherCourse);
    $otherFirm = facultyCashFlowFirm($otherCourse);

    $params = $mismatch === 'quarter'
        ? ['course' => $course, 'quarter' => $otherQuarter, 'firm' => $firm]
        : ['course' => $course, 'quarter' => $quarter, 'firm' => $otherFirm];

    Livewire::actingAs($faculty)
        ->test(QuarterFirmCashFlowStatement::class, $params)
        ->assertForbidden();
})->with(['quarter', 'firm']);

it('shows safe unavailable states for non-closed quarters and missing results', function () {
    $faculty = facultyCashFlowUser(RoleName::FACULTY);
    $course = facultyCashFlowCourse();
    $openQuarter = facultyCashFlowQuarter($course, CourseQuarterState::OPEN);
    $closedQuarter = facultyCashFlowQuarter($course, CourseQuarterState::CLOSED, 2);
    $firm = facultyCashFlowFirm($course);
    facultyCashFlowAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmCashFlowStatement::class, ['course' => $course, 'quarter' => $openQuarter, 'firm' => $firm])
        ->assertSee('Cash Flow Statement is not available until the quarter is closed.')
        ->assertDontSee('Net Cash Provided by Operating Activities');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmCashFlowStatement::class, ['course' => $course, 'quarter' => $closedQuarter, 'firm' => $firm])
        ->assertSee('Cash Flow Statement is not available for this firm yet.')
        ->assertDontSee('Net Cash Provided by Operating Activities');
});

it('renders cash flow line items and cash difference without raw json keys', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyCashFlowSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmCashFlowStatement::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Change in Accounts Receivable')
        ->assertSee('-40.00')
        ->assertSee('Net Cash Provided by Operating Activities')
        ->assertSee('570.00')
        ->assertSee('Net Cash Used in Investing Activities')
        ->assertSee('-145.00')
        ->assertSee('Net Cash Provided by Financing Activities')
        ->assertSee('135.00')
        ->assertSee('Ending Cash')
        ->assertSee('860.00')
        ->assertSee('Cash Difference')
        ->assertSee('35.00')
        ->assertDontSee('cf_net_income')
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('999,999.00');
});

it('does not run ManufacturingCFEngine when viewing cash flow statements', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyCashFlowSetup();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterFirmCashFlowStatement::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Cash Difference');
});

it('does not create or modify engine result rows when viewing cash flow statements', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'engineResult' => $engineResult] = facultyCashFlowSetup();
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;

    Livewire::actingAs($faculty)
        ->test(QuarterFirmCashFlowStatement::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Cash Difference');

    $engineResult->refresh();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($engineResult->results)->toBe($originalPayload)
        ->and($engineResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue();
});

it('links to cash flow from the raw result detail page', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyCashFlowSetup();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]))
        ->assertOk()
        ->assertSee('View Cash Flow')
        ->assertSee(route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $firm]), false);
});
