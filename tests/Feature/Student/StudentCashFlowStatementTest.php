<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Dashboard;
use App\Livewire\Student\Results\CashFlowStatement;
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
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function studentCashFlowUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentCashFlowScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentCashFlowCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => studentCashFlowScenario()->id,
        'name' => 'Student Cash Flow Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function studentCashFlowAssign(User $student, Course $course, ?Firm $firm = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Student Cash Flow Firm']);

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

function studentCashFlowQuarter(Course $course, int $quarterNumber = 1, CourseQuarterState $state = CourseQuarterState::CLOSED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function studentCashFlowPayload(): array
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

function studentCashFlowResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => studentCashFlowPayload(),
            'generated_at' => now()->subDay()->setTime(11, 45),
        ]);
}

it('allows a student with an EngineResult to view their own cash flow statement', function () {
    $student = studentCashFlowUser(RoleName::STUDENT);
    $course = studentCashFlowCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Cash Flow Firm']);
    studentCashFlowAssign($student, $course, $firm);
    $quarter = studentCashFlowQuarter($course, 2);
    studentCashFlowResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(CashFlowStatement::class)
        ->assertOk()
        ->assertSee('Student Cash Flow Course')
        ->assertSee('Q2')
        ->assertSee('Own Cash Flow Firm')
        ->assertSee(now()->subDay()->setTime(11, 45)->format('Y-m-d H:i'))
        ->assertSee("This statement is generated from your firm's submitted decisions.", false)
        ->assertSee('Net Cash Provided by Operating Activities')
        ->assertSee('570.00');
});

it('shows the latest closed quarter that has a result for the assigned firm', function () {
    $student = studentCashFlowUser(RoleName::STUDENT);
    $course = studentCashFlowCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Latest Cash Flow Firm']);
    studentCashFlowAssign($student, $course, $firm);
    $olderQuarter = studentCashFlowQuarter($course, 1);
    $latestQuarter = studentCashFlowQuarter($course, 4);
    studentCashFlowResult($olderQuarter, $firm);
    studentCashFlowResult($latestQuarter, $firm);

    Livewire::actingAs($student)
        ->test(CashFlowStatement::class)
        ->assertSee('Q4')
        ->assertDontSee('Q1');
});

it('shows safe unavailable and missing-result states', function () {
    $student = studentCashFlowUser(RoleName::STUDENT);
    $course = studentCashFlowCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Missing Cash Flow Firm']);
    studentCashFlowAssign($student, $course, $firm);

    Livewire::actingAs($student)
        ->test(CashFlowStatement::class)
        ->assertSee('Cash Flow Statement is not available until a quarter is closed.');

    studentCashFlowQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(CashFlowStatement::class)
        ->assertSee('Cash Flow Statement is not available for your firm yet.')
        ->assertSee('Results are not available for your firm yet.');
});

it('does not show another firm cash flow statement', function () {
    $student = studentCashFlowUser(RoleName::STUDENT);
    $course = studentCashFlowCourse();
    $ownFirm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Cash Flow Firm']);
    $otherFirm = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Other Cash Flow Firm']);
    studentCashFlowAssign($student, $course, $ownFirm);
    $quarter = studentCashFlowQuarter($course, 1);
    studentCashFlowResult($quarter, $otherFirm);

    Livewire::actingAs($student)
        ->test(CashFlowStatement::class)
        ->assertSee('Own Cash Flow Firm')
        ->assertSee('Cash Flow Statement is not available for your firm yet.')
        ->assertDontSee('Other Cash Flow Firm')
        ->assertDontSee('570.00');
});

it('does not allow query parameters to influence course or firm scope', function () {
    $student = studentCashFlowUser(RoleName::STUDENT);
    $otherStudent = studentCashFlowUser(RoleName::STUDENT);
    $ownCourse = studentCashFlowCourse(['name' => 'Own Cash Flow Course']);
    $ownFirm = Firm::factory()->for($ownCourse)->create(['firm_number' => 1, 'name' => 'Own Scoped Cash Flow Firm']);
    studentCashFlowAssign($student, $ownCourse, $ownFirm);

    $otherCourse = studentCashFlowCourse(['name' => 'Other Cash Flow Course']);
    $otherFirm = Firm::factory()->for($otherCourse)->create(['firm_number' => 1, 'name' => 'Other Scoped Cash Flow Firm']);
    studentCashFlowAssign($otherStudent, $otherCourse, $otherFirm);
    $otherQuarter = studentCashFlowQuarter($otherCourse, 5);
    studentCashFlowResult($otherQuarter, $otherFirm);

    $this->actingAs($student)
        ->get(route('student.results.cash-flow', [
            'course_id' => $otherCourse->id,
            'quarter_id' => $otherQuarter->id,
            'firm_id' => $otherFirm->id,
        ]))
        ->assertOk()
        ->assertSee('Own Cash Flow Course')
        ->assertSee('Own Scoped Cash Flow Firm')
        ->assertDontSee('Other Cash Flow Course')
        ->assertDontSee('Other Scoped Cash Flow Firm')
        ->assertDontSee('>Q5<', false);
});

it('denies faculty-only and admin-only users', function (RoleName $role) {
    $user = studentCashFlowUser($role);

    $this->actingAs($user)
        ->get(route('student.results.cash-flow'))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::ADMIN,
]);

it('links from the dashboard only when the student firm has a result', function () {
    $student = studentCashFlowUser(RoleName::STUDENT);
    $course = studentCashFlowCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Dashboard Cash Flow Firm']);
    studentCashFlowAssign($student, $course, $firm);
    $quarter = studentCashFlowQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertDontSee('View Cash Flow')
        ->assertDontSee(route('student.results.cash-flow'), false);

    studentCashFlowResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('View Cash Flow')
        ->assertSee(route('student.results.cash-flow'), false);
});

it('does not render raw json to students', function () {
    $student = studentCashFlowUser(RoleName::STUDENT);
    $course = studentCashFlowCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Raw Cash Flow Firm']);
    studentCashFlowAssign($student, $course, $firm);
    $quarter = studentCashFlowQuarter($course, 1);
    studentCashFlowResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(CashFlowStatement::class)
        ->assertSee('Cash Difference')
        ->assertDontSee('cf_net_income')
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('999,999.00')
        ->assertDontSee('results&quot;');
});

it('does not run ManufacturingCFEngine when viewing the student cash flow statement', function () {
    $student = studentCashFlowUser(RoleName::STUDENT);
    $course = studentCashFlowCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Engine Cash Flow Firm']);
    studentCashFlowAssign($student, $course, $firm);
    $quarter = studentCashFlowQuarter($course, 1);
    studentCashFlowResult($quarter, $firm);

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($student)
        ->test(CashFlowStatement::class)
        ->assertSee('Cash Difference');
});

it('does not create or modify engine results when viewing the student cash flow statement', function () {
    $student = studentCashFlowUser(RoleName::STUDENT);
    $course = studentCashFlowCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Mutate Cash Flow Firm']);
    studentCashFlowAssign($student, $course, $firm);
    $quarter = studentCashFlowQuarter($course, 1);
    $engineResult = studentCashFlowResult($quarter, $firm);
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;

    Livewire::actingAs($student)
        ->test(CashFlowStatement::class)
        ->assertSee('Cash Difference');

    $engineResult->refresh();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($engineResult->results)->toBe($originalPayload)
        ->and($engineResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue();
});

it('adds only approved statement result routes for this task', function () {
    expect(Route::has('student.results.income-statement'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.income-statement'))->toBeTrue()
        ->and(Route::has('student.results.balance-sheet'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.balance-sheet'))->toBeTrue()
        ->and(Route::has('student.results.cash-flow'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.cash-flow'))->toBeTrue()
        ->and(Route::has('student.results.notes'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.notes'))->toBeTrue()
        ->and(Route::has('student.courses.quarters.firms.result'))->toBeFalse();
});
