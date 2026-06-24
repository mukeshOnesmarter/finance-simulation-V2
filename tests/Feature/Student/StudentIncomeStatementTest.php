<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Dashboard;
use App\Livewire\Student\Results\IncomeStatement;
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

function studentIncomeStatementUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentIncomeStatementScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentIncomeStatementCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => studentIncomeStatementScenario()->id,
        'name' => 'Student Income Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function studentIncomeStatementAssign(User $student, Course $course, ?Firm $firm = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Student Income Firm']);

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

function studentIncomeStatementQuarter(Course $course, int $quarterNumber = 1, CourseQuarterState $state = CourseQuarterState::CLOSED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function studentIncomeStatementPayload(): array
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

function studentIncomeStatementResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => studentIncomeStatementPayload(),
            'generated_at' => now()->subDay()->setTime(11, 45),
        ]);
}

it('allows a student with an EngineResult to view their own income statement', function () {
    $student = studentIncomeStatementUser(RoleName::STUDENT);
    $course = studentIncomeStatementCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Income Firm']);
    studentIncomeStatementAssign($student, $course, $firm);
    $quarter = studentIncomeStatementQuarter($course, 2);
    studentIncomeStatementResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(IncomeStatement::class)
        ->assertOk()
        ->assertSee('Student Income Course')
        ->assertSee('Q2')
        ->assertSee('Own Income Firm')
        ->assertSee(now()->subDay()->setTime(11, 45)->format('Y-m-d H:i'))
        ->assertSee("This statement is generated from your firm's submitted decisions.", false)
        ->assertSee('Net Income')
        ->assertSee('460.00');
});

it('shows the latest closed quarter that has a result for the assigned firm', function () {
    $student = studentIncomeStatementUser(RoleName::STUDENT);
    $course = studentIncomeStatementCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Latest Firm']);
    studentIncomeStatementAssign($student, $course, $firm);
    $olderQuarter = studentIncomeStatementQuarter($course, 1);
    $latestQuarter = studentIncomeStatementQuarter($course, 4);
    studentIncomeStatementResult($olderQuarter, $firm);
    studentIncomeStatementResult($latestQuarter, $firm);

    Livewire::actingAs($student)
        ->test(IncomeStatement::class)
        ->assertSee('Q4')
        ->assertDontSee('Q1');
});

it('shows safe unavailable and missing-result states', function () {
    $student = studentIncomeStatementUser(RoleName::STUDENT);
    $course = studentIncomeStatementCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Missing Income Firm']);
    studentIncomeStatementAssign($student, $course, $firm);

    Livewire::actingAs($student)
        ->test(IncomeStatement::class)
        ->assertSee('Income Statement is not available until a quarter is closed.');

    studentIncomeStatementQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(IncomeStatement::class)
        ->assertSee('Income Statement is not available for your firm yet.')
        ->assertSee('Results are not available for your firm yet.');
});

it('does not show another firm statement', function () {
    $student = studentIncomeStatementUser(RoleName::STUDENT);
    $course = studentIncomeStatementCourse();
    $ownFirm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Firm']);
    $otherFirm = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Other Firm']);
    studentIncomeStatementAssign($student, $course, $ownFirm);
    $quarter = studentIncomeStatementQuarter($course, 1);
    studentIncomeStatementResult($quarter, $otherFirm);

    Livewire::actingAs($student)
        ->test(IncomeStatement::class)
        ->assertSee('Own Firm')
        ->assertSee('Income Statement is not available for your firm yet.')
        ->assertDontSee('Other Firm')
        ->assertDontSee('460.00');
});

it('does not allow query parameters to influence course or firm scope', function () {
    $student = studentIncomeStatementUser(RoleName::STUDENT);
    $otherStudent = studentIncomeStatementUser(RoleName::STUDENT);
    $ownCourse = studentIncomeStatementCourse(['name' => 'Own Student Course']);
    $ownFirm = Firm::factory()->for($ownCourse)->create(['firm_number' => 1, 'name' => 'Own Scoped Firm']);
    studentIncomeStatementAssign($student, $ownCourse, $ownFirm);

    $otherCourse = studentIncomeStatementCourse(['name' => 'Other Student Course']);
    $otherFirm = Firm::factory()->for($otherCourse)->create(['firm_number' => 1, 'name' => 'Other Scoped Firm']);
    studentIncomeStatementAssign($otherStudent, $otherCourse, $otherFirm);
    $otherQuarter = studentIncomeStatementQuarter($otherCourse, 5);
    studentIncomeStatementResult($otherQuarter, $otherFirm);

    $this->actingAs($student)
        ->get(route('student.results.income-statement', [
            'course_id' => $otherCourse->id,
            'quarter_id' => $otherQuarter->id,
            'firm_id' => $otherFirm->id,
        ]))
        ->assertOk()
        ->assertSee('Own Student Course')
        ->assertSee('Own Scoped Firm')
        ->assertDontSee('Other Student Course')
        ->assertDontSee('Other Scoped Firm')
        ->assertDontSeeText('Q5');
});

it('denies faculty-only and admin-only users', function (RoleName $role) {
    $user = studentIncomeStatementUser($role);

    $this->actingAs($user)
        ->get(route('student.results.income-statement'))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::ADMIN,
]);

it('links from the dashboard only when the student firm has a result', function () {
    $student = studentIncomeStatementUser(RoleName::STUDENT);
    $course = studentIncomeStatementCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Dashboard Firm']);
    studentIncomeStatementAssign($student, $course, $firm);
    $quarter = studentIncomeStatementQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertDontSee('View Income Statement')
        ->assertDontSee(route('student.results.income-statement'), false);

    studentIncomeStatementResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('View Income Statement')
        ->assertSee(route('student.results.income-statement'), false);
});

it('does not render raw json to students', function () {
    $student = studentIncomeStatementUser(RoleName::STUDENT);
    $course = studentIncomeStatementCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Raw Firm']);
    studentIncomeStatementAssign($student, $course, $firm);
    $quarter = studentIncomeStatementQuarter($course, 1);
    studentIncomeStatementResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(IncomeStatement::class)
        ->assertSee('Net Income')
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('bs_cash')
        ->assertDontSee('999,999.00')
        ->assertDontSee('results&quot;');
});

it('does not run ManufacturingCFEngine when viewing the student income statement', function () {
    $student = studentIncomeStatementUser(RoleName::STUDENT);
    $course = studentIncomeStatementCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Engine Firm']);
    studentIncomeStatementAssign($student, $course, $firm);
    $quarter = studentIncomeStatementQuarter($course, 1);
    studentIncomeStatementResult($quarter, $firm);

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($student)
        ->test(IncomeStatement::class)
        ->assertSee('Net Income');
});

it('does not create or modify engine results when viewing the student income statement', function () {
    $student = studentIncomeStatementUser(RoleName::STUDENT);
    $course = studentIncomeStatementCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Mutate Firm']);
    studentIncomeStatementAssign($student, $course, $firm);
    $quarter = studentIncomeStatementQuarter($course, 1);
    $engineResult = studentIncomeStatementResult($quarter, $firm);
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;

    Livewire::actingAs($student)
        ->test(IncomeStatement::class)
        ->assertSee('Net Income');

    $engineResult->refresh();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($engineResult->results)->toBe($originalPayload)
        ->and($engineResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue();
});

it('keeps approved statement result route boundaries', function () {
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
