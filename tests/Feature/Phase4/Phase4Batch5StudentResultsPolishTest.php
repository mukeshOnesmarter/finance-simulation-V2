<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Dashboard;
use App\Livewire\Student\Results\BalanceSheet;
use App\Livewire\Student\Results\CashFlowStatement;
use App\Livewire\Student\Results\FinancialResults;
use App\Livewire\Student\Results\IncomeStatement;
use App\Livewire\Student\Results\Notes;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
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

function task102StudentUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function task102StudentScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function task102StudentCourse(string $name = 'Batch 5 Student Results Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => task102StudentScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function task102StudentQuarter(Course $course, int $quarterNumber = 1, CourseQuarterState $state = CourseQuarterState::CLOSED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(3),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function task102StudentFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function task102StudentAssign(User $student, Course $course, Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => $state,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);

    FirmTeamMember::factory()->for($firm)->for($student)->create([
        'active' => true,
        'removed_at' => null,
    ]);

    return $enrollment;
}

function task102StudentPayload(array $overrides = []): array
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
        'bs_cash' => 900.0,
        'bs_ar' => 100.0,
        'bs_inventory' => 200.0,
        'bs_prepaid' => 50.0,
        'bs_ppe_gross' => 1000.0,
        'bs_accum_depr' => 250.0,
        'bs_rou' => 40.0,
        'bs_tech_net' => 60.0,
        'bs_common' => 500.0,
        'bs_retained' => 200.0,
        'bs_curr_ni' => 460.0,
        'cf_net_income' => 460.0,
        'cf_depr' => 40.0,
        'cf_ar_chg' => 25.0,
        'cf_ap_chg' => 15.0,
        'n2_r1_p1' => 100.0,
        'n2_r1_p2' => 110.0,
        'n2_rebate_open' => 10.0,
        'n2_rebate_added' => 20.0,
        'n2_rebate_paid' => 5.0,
        'n3_raw_mat' => 30.0,
        'n3_wip' => 40.0,
        'n3_fg' => 50.0,
        'n4_mfg_gross' => 600.0,
        'n5_balance' => 300.0,
        'n6_supplier' => 75.0,
    ], $overrides);
}

function task102StudentResult(CourseQuarter $quarter, Firm $firm, array $overrides = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => task102StudentPayload($overrides),
            'generated_at' => now()->subDay()->setTime(12, 30),
        ]);
}

function task102StudentFixture(): array
{
    $studentA = task102StudentUser(RoleName::STUDENT);
    $studentB = task102StudentUser(RoleName::STUDENT);
    $course = task102StudentCourse();
    $quarter = task102StudentQuarter($course, 2);
    $firmA = task102StudentFirm($course, 1, 'Student Firm A');
    $firmB = task102StudentFirm($course, 2, 'Student Firm B');

    task102StudentAssign($studentA, $course, $firmA);
    task102StudentAssign($studentB, $course, $firmB);

    $engineResult = task102StudentResult($quarter, $firmA);
    task102StudentResult($quarter, $firmB, [
        'is_p1_rev' => 888888.0,
        'bs_cash' => 777777.0,
        'cf_net_income' => 666666.0,
        'n5_balance' => 555555.0,
    ]);

    return compact('studentA', 'studentB', 'course', 'quarter', 'firmA', 'firmB', 'engineResult');
}

it('covers the student dashboard to financial results workflow', function () {
    [
        'studentA' => $student,
        'course' => $course,
        'firmA' => $firm,
    ] = task102StudentFixture();

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertOk()
        ->assertSee('Results Available')
        ->assertSee('Quarter 2')
        ->assertSee("Your firm's results have been generated.", false)
        ->assertSee(route('student.results.index'), false);

    Livewire::actingAs($student)
        ->test(FinancialResults::class)
        ->assertOk()
        ->assertSee('Batch 5 Student Results Course')
        ->assertSee('Q2')
        ->assertSee('Student Firm A')
        ->assertSee(route('student.results.income-statement'), false)
        ->assertSee(route('student.results.balance-sheet'), false)
        ->assertSee(route('student.results.cash-flow'), false)
        ->assertSee(route('student.results.notes'), false)
        ->assertDontSee('Student Firm B');

    foreach ([
        IncomeStatement::class => 'Net Income',
        BalanceSheet::class => 'Total Assets',
        CashFlowStatement::class => 'Net Cash Provided by Operating Activities',
        Notes::class => 'Debt Balance',
    ] as $component => $expectedText) {
        Livewire::actingAs($student)
            ->test($component)
            ->assertOk()
            ->assertSee('Batch 5 Student Results Course')
            ->assertSee('Q2')
            ->assertSee('Student Firm A')
            ->assertSee($expectedText)
            ->assertSee("firm's submitted decisions", false)
            ->assertDontSee('Student Firm B')
            ->assertDontSee('is_p1_rev')
            ->assertDontSee('bs_cash')
            ->assertDontSee('cf_net_income')
            ->assertDontSee('n5_balance')
            ->assertDontSee('888,888.00')
            ->assertDontSee('777,777.00')
            ->assertDontSee('666,666.00')
            ->assertDontSee('555,555.00')
            ->assertDontSee('results&quot;');
    }
});

it('keeps student result views read-only without side effects', function () {
    ['studentA' => $student] = task102StudentFixture();

    $originalResultCount = EngineResult::query()->count();
    $originalResults = EngineResult::query()
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (EngineResult $result): array => [$result->id => [
            'results' => $result->results,
            'generated_at' => $result->generated_at?->toDateTimeString(),
            'updated_at' => $result->updated_at?->toDateTimeString(),
        ]])
        ->all();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('student result pages must not run the engine');
        }
    });

    foreach ([
        Dashboard::class,
        FinancialResults::class,
        IncomeStatement::class,
        BalanceSheet::class,
        CashFlowStatement::class,
        Notes::class,
    ] as $component) {
        Livewire::actingAs($student)
            ->test($component)
            ->assertOk();
    }

    $currentResults = EngineResult::query()
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (EngineResult $result): array => [$result->id => [
            'results' => $result->results,
            'generated_at' => $result->generated_at?->toDateTimeString(),
            'updated_at' => $result->updated_at?->toDateTimeString(),
        ]])
        ->all();

    expect(EngineResult::query()->count())->toBe($originalResultCount)
        ->and($currentResults)->toBe($originalResults);
});
