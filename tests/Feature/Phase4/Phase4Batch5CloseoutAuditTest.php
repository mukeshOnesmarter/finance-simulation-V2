<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmBalanceSheet;
use App\Livewire\Faculty\Courses\QuarterFirmCashFlowStatement;
use App\Livewire\Faculty\Courses\QuarterFirmComparison;
use App\Livewire\Faculty\Courses\QuarterFirmFinancialResults;
use App\Livewire\Faculty\Courses\QuarterFirmIncomeStatement;
use App\Livewire\Faculty\Courses\QuarterFirmNotes;
use App\Livewire\Faculty\Courses\QuarterFirmResult;
use App\Livewire\Faculty\Courses\QuarterFirmStatementPack;
use App\Livewire\Faculty\Courses\QuarterResults;
use App\Livewire\Student\Dashboard;
use App\Livewire\Student\Results\BalanceSheet as StudentBalanceSheet;
use App\Livewire\Student\Results\CashFlowStatement as StudentCashFlowStatement;
use App\Livewire\Student\Results\FinancialResults as StudentFinancialResults;
use App\Livewire\Student\Results\IncomeStatement as StudentIncomeStatement;
use App\Livewire\Student\Results\Notes as StudentNotes;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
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

function task103AuditUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function task103AuditScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function task103AuditCourse(string $name = 'Batch 5 Closeout Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => task103AuditScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function task103AuditAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function task103AuditQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(3),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function task103AuditFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function task103AuditAssignStudent(User $student, Course $course, Firm $firm): Enrollment
{
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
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

function task103AuditPayload(array $overrides = []): array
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
        'n3_raw_mat' => 30.0,
        'n3_wip' => 40.0,
        'n3_fg' => 50.0,
        'n4_mfg_gross' => 600.0,
        'n5_balance' => 300.0,
        'n6_supplier' => 75.0,
    ], $overrides);
}

function task103AuditResult(CourseQuarter $quarter, Firm $firm, array $overrides = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => task103AuditPayload($overrides),
            'generated_at' => now()->subDay()->setTime(14, 0),
        ]);
}

function task103AuditDecision(CourseQuarter $quarter, Firm $firm): FirmQuarterDecision
{
    return FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => 'forecasting',
            'decisions' => ['forecast_p1_r1' => 100],
            'submitted_at' => now()->subDays(2),
            'locked_at' => now()->subDay(),
        ]);
}

function task103AuditFixture(): array
{
    $faculty = task103AuditUser(RoleName::FACULTY);
    $student = task103AuditUser(RoleName::STUDENT);
    $missingStudent = task103AuditUser(RoleName::STUDENT);
    $course = task103AuditCourse();
    $quarter = task103AuditQuarter($course);
    $completeFirm = task103AuditFirm($course, 1, 'Complete Audit Firm');
    $secondFirm = task103AuditFirm($course, 2, 'Second Audit Firm');
    $missingFirm = task103AuditFirm($course, 3, 'Missing Audit Firm');
    $invalidFirm = task103AuditFirm($course, 4, 'Invalid Audit Firm');

    task103AuditAssignFaculty($course, $faculty);
    task103AuditAssignStudent($student, $course, $completeFirm);
    task103AuditAssignStudent($missingStudent, $course, $missingFirm);

    $completeResult = task103AuditResult($quarter, $completeFirm);
    $secondResult = task103AuditResult($quarter, $secondFirm, ['is_p1_rev' => 800.0, 'bs_cash' => 650.0]);
    $invalidResult = EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($invalidFirm)
        ->create([
            'results' => ['is_p1_rev' => 50.0],
            'generated_at' => now()->subDay()->setTime(14, 5),
        ]);

    $completeDecision = task103AuditDecision($quarter, $completeFirm);
    $secondDecision = task103AuditDecision($quarter, $secondFirm);

    return compact(
        'faculty',
        'student',
        'missingStudent',
        'course',
        'quarter',
        'completeFirm',
        'secondFirm',
        'missingFirm',
        'invalidFirm',
        'completeResult',
        'secondResult',
        'invalidResult',
        'completeDecision',
        'secondDecision',
    );
}

it('keeps the approved Batch 5 result route inventory explicit', function () {
    $approvedRoutes = [
        'faculty.courses.quarters.results',
        'faculty.courses.quarters.firms.result',
        'faculty.courses.quarters.firms.financial-results',
        'faculty.courses.quarters.firms.income-statement',
        'faculty.courses.quarters.firms.balance-sheet',
        'faculty.courses.quarters.firms.cash-flow',
        'faculty.courses.quarters.firms.notes',
        'faculty.courses.quarters.firm-comparison',
        'faculty.courses.quarters.firms.statement-pack',
        'student.results.index',
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
    ];

    foreach ($approvedRoutes as $routeName) {
        expect(Route::has($routeName))->toBeTrue();
    }

    foreach ([
        'student.results.raw',
        'student.results.result',
        'student.results.detail',
        'student.results.firm-comparison',
        'student.results.comparison',
        'student.results.statement-pack',
        'student.results.print',
        'student.results.export',
        'student.results.pdf',
        'student.results.csv',
        'student.results.excel',
        'student.results.certification',
        'student.results.edit',
        'faculty.courses.quarters.firms.statement-pack.pdf',
        'faculty.courses.quarters.firms.statement-pack.export',
        'faculty.courses.quarters.firms.statement-pack.csv',
        'faculty.courses.quarters.firms.statement-pack.excel',
        'faculty.courses.quarters.firms.certification',
        'faculty.courses.quarters.firms.result.edit',
        'faculty.courses.quarters.reopen',
        'faculty.courses.quarters.reverse',
    ] as $routeName) {
        expect(Route::has($routeName))->toBeFalse();
    }
});

it('audits faculty navigation consistency through comparison detail statements and statement pack', function () {
    [
        'faculty' => $faculty,
        'course' => $course,
        'quarter' => $quarter,
        'completeFirm' => $firm,
    ] = task103AuditFixture();

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee(route('faculty.courses.quarters.firm-comparison', [$course, $quarter]), false)
        ->assertSee(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firm]), false);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Complete Audit Firm')
        ->assertSee('Second Audit Firm')
        ->assertSee('Missing Audit Firm')
        ->assertSee(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]), false);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmFinancialResults::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee(route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $firm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $firm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $firm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.notes', [$course, $quarter, $firm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.statement-pack', [$course, $quarter, $firm]), false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firm]))
        ->assertSee(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]), false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]))
        ->assertOk()
        ->assertSee(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $firm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $firm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $firm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.notes', [$course, $quarter, $firm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.statement-pack', [$course, $quarter, $firm]), false);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Income Statement')
        ->assertSee('Balance Sheet')
        ->assertSee('Cash Flow Statement')
        ->assertSee('Notes');
});

it('audits student navigation consistency without raw detail statement pack or faculty links', function () {
    ['student' => $student] = task103AuditFixture();

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee(route('student.results.index'), false)
        ->assertSee(route('student.results.income-statement'), false)
        ->assertSee(route('student.results.balance-sheet'), false)
        ->assertSee(route('student.results.cash-flow'), false)
        ->assertSee(route('student.results.notes'), false);

    Livewire::actingAs($student)
        ->test(StudentFinancialResults::class)
        ->assertSee(route('student.results.income-statement'), false)
        ->assertSee(route('student.results.balance-sheet'), false)
        ->assertSee(route('student.results.cash-flow'), false)
        ->assertSee(route('student.results.notes'), false);

    foreach ([StudentIncomeStatement::class, StudentBalanceSheet::class, StudentCashFlowStatement::class, StudentNotes::class] as $component) {
        Livewire::actingAs($student)
            ->test($component)
            ->assertSee(route('student.results.index'), false)
            ->assertSee(route('student.results.income-statement'), false)
            ->assertSee(route('student.results.balance-sheet'), false)
            ->assertSee(route('student.results.cash-flow'), false)
            ->assertSee(route('student.results.notes'), false)
            ->assertDontSee('Raw Detail')
            ->assertDontSee('EngineResult')
            ->assertDontSee('Statement Pack')
            ->assertDontSee('Compare firms')
            ->assertDontSee('firm-comparison');
    }
});

it('audits read only pages for no engine invocation or persistence side effects', function () {
    [
        'faculty' => $faculty,
        'student' => $student,
        'course' => $course,
        'quarter' => $quarter,
        'completeFirm' => $firm,
    ] = task103AuditFixture();

    $originalQuarterState = $quarter->state;
    $originalResults = EngineResult::query()
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (EngineResult $result): array => [$result->id => [
            'results' => $result->results,
            'generated_at' => $result->generated_at?->toDateTimeString(),
            'updated_at' => $result->updated_at?->toDateTimeString(),
        ]])
        ->all();
    $originalDecisions = FirmQuarterDecision::query()
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (FirmQuarterDecision $decision): array => [$decision->id => [
            'decisions' => $decision->decisions,
            'locked_at' => $decision->locked_at?->toDateTimeString(),
            'updated_at' => $decision->updated_at?->toDateTimeString(),
        ]])
        ->all();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('Batch 5 closeout read-only pages must not run the engine');
        }
    });

    foreach ([
        QuarterFirmComparison::class => ['course' => $course, 'quarter' => $quarter],
        QuarterFirmFinancialResults::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmResult::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmIncomeStatement::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmBalanceSheet::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmCashFlowStatement::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmNotes::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmStatementPack::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
    ] as $component => $params) {
        Livewire::actingAs($faculty)->test($component, $params)->assertOk();
    }

    foreach ([StudentFinancialResults::class, StudentIncomeStatement::class, StudentBalanceSheet::class, StudentCashFlowStatement::class, StudentNotes::class] as $component) {
        Livewire::actingAs($student)->test($component)->assertOk();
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
    $currentDecisions = FirmQuarterDecision::query()
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (FirmQuarterDecision $decision): array => [$decision->id => [
            'decisions' => $decision->decisions,
            'locked_at' => $decision->locked_at?->toDateTimeString(),
            'updated_at' => $decision->updated_at?->toDateTimeString(),
        ]])
        ->all();

    expect($currentResults)->toBe($originalResults)
        ->and($currentDecisions)->toBe($originalDecisions)
        ->and($quarter->refresh()->state)->toBe($originalQuarterState);
});

it('audits student pages for raw json boundaries while allowing faculty diagnostic keys', function () {
    [
        'faculty' => $faculty,
        'student' => $student,
        'course' => $course,
        'quarter' => $quarter,
        'completeFirm' => $firm,
    ] = task103AuditFixture();

    foreach ([StudentFinancialResults::class, StudentIncomeStatement::class, StudentBalanceSheet::class, StudentCashFlowStatement::class, StudentNotes::class] as $component) {
        Livewire::actingAs($student)
            ->test($component)
            ->assertDontSee('is_p1_rev')
            ->assertDontSee('bs_cash')
            ->assertDontSee('cf_net_income')
            ->assertDontSee('n5_balance')
            ->assertDontSee('Raw Detail')
            ->assertDontSee('EngineResult');
    }

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('is_p1_rev')
        ->assertSee('bs_cash')
        ->assertSee('cf_net_income')
        ->assertSee('n5_balance');
});

it('audits missing and invalid result states', function () {
    [
        'faculty' => $faculty,
        'missingStudent' => $missingStudent,
        'course' => $course,
        'quarter' => $quarter,
        'missingFirm' => $missingFirm,
        'invalidFirm' => $invalidFirm,
    ] = task103AuditFixture();

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Missing Audit Firm')
        ->assertSee('Missing')
        ->assertSee('Invalid Audit Firm')
        ->assertSee('Invalid field count');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Missing Audit Firm')
        ->assertSee('Invalid Audit Firm')
        ->assertSee('Invalid field count');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmFinancialResults::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $missingFirm])
        ->assertSee('Financial results are not available for this firm yet.');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $missingFirm])
        ->assertSee('Statement pack is not available for this firm yet.');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $invalidFirm])
        ->assertSee('Invalid field count');

    Livewire::actingAs($missingStudent)
        ->test(StudentFinancialResults::class)
        ->assertSee('Financial results are not available for your firm yet.');
});
