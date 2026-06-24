<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Dashboard;
use App\Livewire\Student\Results\BalanceSheet;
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

function studentBalanceSheetUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentBalanceSheetScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentBalanceSheetCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => studentBalanceSheetScenario()->id,
        'name' => 'Student Balance Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function studentBalanceSheetAssign(User $student, Course $course, ?Firm $firm = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Student Balance Firm']);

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

function studentBalanceSheetQuarter(Course $course, int $quarterNumber = 1, CourseQuarterState $state = CourseQuarterState::CLOSED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function studentBalanceSheetPayload(): array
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

function studentBalanceSheetResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => studentBalanceSheetPayload(),
            'generated_at' => now()->subDay()->setTime(11, 45),
        ]);
}

it('allows a student with an EngineResult to view their own balance sheet', function () {
    $student = studentBalanceSheetUser(RoleName::STUDENT);
    $course = studentBalanceSheetCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Balance Firm']);
    studentBalanceSheetAssign($student, $course, $firm);
    $quarter = studentBalanceSheetQuarter($course, 2);
    studentBalanceSheetResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(BalanceSheet::class)
        ->assertOk()
        ->assertSee('Student Balance Course')
        ->assertSee('Q2')
        ->assertSee('Own Balance Firm')
        ->assertSee(now()->subDay()->setTime(11, 45)->format('Y-m-d H:i'))
        ->assertSee("This statement is generated from your firm's submitted decisions.", false)
        ->assertSee('Total Assets')
        ->assertSee('1,590.00');
});

it('shows the latest closed quarter that has a result for the assigned firm', function () {
    $student = studentBalanceSheetUser(RoleName::STUDENT);
    $course = studentBalanceSheetCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Latest Balance Firm']);
    studentBalanceSheetAssign($student, $course, $firm);
    $olderQuarter = studentBalanceSheetQuarter($course, 1);
    $latestQuarter = studentBalanceSheetQuarter($course, 4);
    studentBalanceSheetResult($olderQuarter, $firm);
    studentBalanceSheetResult($latestQuarter, $firm);

    Livewire::actingAs($student)
        ->test(BalanceSheet::class)
        ->assertSee('Q4')
        ->assertDontSeeText('Q1');
});

it('shows safe unavailable and missing-result states', function () {
    $student = studentBalanceSheetUser(RoleName::STUDENT);
    $course = studentBalanceSheetCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Missing Balance Firm']);
    studentBalanceSheetAssign($student, $course, $firm);

    Livewire::actingAs($student)
        ->test(BalanceSheet::class)
        ->assertSee('Balance Sheet is not available until a quarter is closed.');

    studentBalanceSheetQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(BalanceSheet::class)
        ->assertSee('Balance Sheet is not available for your firm yet.')
        ->assertSee('Results are not available for your firm yet.');
});

it('does not show another firm balance sheet', function () {
    $student = studentBalanceSheetUser(RoleName::STUDENT);
    $course = studentBalanceSheetCourse();
    $ownFirm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Balance Firm']);
    $otherFirm = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Other Balance Firm']);
    studentBalanceSheetAssign($student, $course, $ownFirm);
    $quarter = studentBalanceSheetQuarter($course, 1);
    studentBalanceSheetResult($quarter, $otherFirm);

    Livewire::actingAs($student)
        ->test(BalanceSheet::class)
        ->assertSee('Own Balance Firm')
        ->assertSee('Balance Sheet is not available for your firm yet.')
        ->assertDontSee('Other Balance Firm')
        ->assertDontSee('1,590.00');
});

it('does not allow query parameters to influence course or firm scope', function () {
    $student = studentBalanceSheetUser(RoleName::STUDENT);
    $otherStudent = studentBalanceSheetUser(RoleName::STUDENT);
    $ownCourse = studentBalanceSheetCourse(['name' => 'Own Balance Course']);
    $ownFirm = Firm::factory()->for($ownCourse)->create(['firm_number' => 1, 'name' => 'Own Scoped Balance Firm']);
    studentBalanceSheetAssign($student, $ownCourse, $ownFirm);

    $otherCourse = studentBalanceSheetCourse(['name' => 'Other Balance Course']);
    $otherFirm = Firm::factory()->for($otherCourse)->create(['firm_number' => 1, 'name' => 'Other Scoped Balance Firm']);
    studentBalanceSheetAssign($otherStudent, $otherCourse, $otherFirm);
    $otherQuarter = studentBalanceSheetQuarter($otherCourse, 5);
    studentBalanceSheetResult($otherQuarter, $otherFirm);

    $this->actingAs($student)
        ->get(route('student.results.balance-sheet', [
            'course_id' => $otherCourse->id,
            'quarter_id' => $otherQuarter->id,
            'firm_id' => $otherFirm->id,
        ]))
        ->assertOk()
        ->assertSee('Own Balance Course')
        ->assertSee('Own Scoped Balance Firm')
        ->assertDontSee('Other Balance Course')
        ->assertDontSee('Other Scoped Balance Firm')
        ->assertDontSeeText('Q5');
});

it('denies faculty-only and admin-only users', function (RoleName $role) {
    $user = studentBalanceSheetUser($role);

    $this->actingAs($user)
        ->get(route('student.results.balance-sheet'))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::ADMIN,
]);

it('links from the dashboard only when the student firm has a result', function () {
    $student = studentBalanceSheetUser(RoleName::STUDENT);
    $course = studentBalanceSheetCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Dashboard Balance Firm']);
    studentBalanceSheetAssign($student, $course, $firm);
    $quarter = studentBalanceSheetQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertDontSee('View Balance Sheet')
        ->assertDontSee(route('student.results.balance-sheet'), false);

    studentBalanceSheetResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('View Balance Sheet')
        ->assertSee(route('student.results.balance-sheet'), false);
});

it('does not render raw json to students', function () {
    $student = studentBalanceSheetUser(RoleName::STUDENT);
    $course = studentBalanceSheetCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Raw Balance Firm']);
    studentBalanceSheetAssign($student, $course, $firm);
    $quarter = studentBalanceSheetQuarter($course, 1);
    studentBalanceSheetResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(BalanceSheet::class)
        ->assertSee('Balance Difference')
        ->assertDontSee('bs_cash')
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('999,999.00')
        ->assertDontSee('results&quot;');
});

it('does not run ManufacturingCFEngine when viewing the student balance sheet', function () {
    $student = studentBalanceSheetUser(RoleName::STUDENT);
    $course = studentBalanceSheetCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Engine Balance Firm']);
    studentBalanceSheetAssign($student, $course, $firm);
    $quarter = studentBalanceSheetQuarter($course, 1);
    studentBalanceSheetResult($quarter, $firm);

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($student)
        ->test(BalanceSheet::class)
        ->assertSee('Balance Difference');
});

it('does not create or modify engine results when viewing the student balance sheet', function () {
    $student = studentBalanceSheetUser(RoleName::STUDENT);
    $course = studentBalanceSheetCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Mutate Balance Firm']);
    studentBalanceSheetAssign($student, $course, $firm);
    $quarter = studentBalanceSheetQuarter($course, 1);
    $engineResult = studentBalanceSheetResult($quarter, $firm);
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;

    Livewire::actingAs($student)
        ->test(BalanceSheet::class)
        ->assertSee('Balance Difference');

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
