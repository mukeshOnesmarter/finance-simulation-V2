<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmBalanceSheet;
use App\Livewire\Faculty\Courses\QuarterFirmCashFlowStatement;
use App\Livewire\Faculty\Courses\QuarterFirmFinancialResults;
use App\Livewire\Faculty\Courses\QuarterFirmIncomeStatement;
use App\Livewire\Faculty\Courses\QuarterFirmNotes;
use App\Livewire\Faculty\Courses\QuarterFirmResult;
use App\Livewire\Faculty\Courses\QuarterManagement;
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
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase4WorkflowUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase4WorkflowScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase4WorkflowCourse(): Course
{
    return Course::factory()->create([
        'scenario_id' => phase4WorkflowScenario()->id,
        'name' => 'Phase 4 Workflow Course',
        'state' => CourseState::ACTIVE,
    ]);
}

function phase4WorkflowAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function phase4WorkflowQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::OPEN, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => $state === CourseQuarterState::OPEN ? now() : now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function phase4WorkflowFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function phase4WorkflowDecision(CourseQuarter $quarter, Firm $firm, string $category = 'forecasting'): FirmQuarterDecision
{
    return FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => $category,
            'decisions' => [
                'forecast_p1_r1' => 120,
                'forecast_p1_r2' => 125,
                'forecast_p1_r3' => 130,
                'forecast_p2_r1' => 240,
                'forecast_p2_r2' => 245,
                'forecast_p2_r3' => 250,
                'forecast_confidence' => 'high',
            ],
        ]);
}

function phase4WorkflowAssignStudent(User $student, Course $course, Firm $firm): Enrollment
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

function phase4WorkflowBuildOpenCourse(): array
{
    $faculty = phase4WorkflowUser(RoleName::FACULTY);
    $studentA = phase4WorkflowUser(RoleName::STUDENT);
    $studentB = phase4WorkflowUser(RoleName::STUDENT);
    $course = phase4WorkflowCourse();
    $quarter = phase4WorkflowQuarter($course);
    $firmA = phase4WorkflowFirm($course, 1, 'Workflow Firm A');
    $firmB = phase4WorkflowFirm($course, 2, 'Workflow Firm B');
    $decisionA = phase4WorkflowDecision($quarter, $firmA);
    $decisionB = phase4WorkflowDecision($quarter, $firmB);

    phase4WorkflowAssignFaculty($course, $faculty);
    phase4WorkflowAssignStudent($studentA, $course, $firmA);
    phase4WorkflowAssignStudent($studentB, $course, $firmB);

    return compact('faculty', 'studentA', 'studentB', 'course', 'quarter', 'firmA', 'firmB', 'decisionA', 'decisionB');
}

it('covers the full faculty-to-student financial results workflow after quarter close', function () {
    [
        'faculty' => $faculty,
        'studentA' => $studentA,
        'course' => $course,
        'quarter' => $quarter,
        'firmA' => $firmA,
        'firmB' => $firmB,
        'decisionA' => $decisionA,
        'decisionB' => $decisionB,
    ] = phase4WorkflowBuildOpenCourse();

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('closeCurrentQuarter')
        ->assertHasNoErrors()
        ->assertDispatched('quarter-closed');

    $quarter->refresh();
    $decisionA->refresh();
    $decisionB->refresh();
    $engineResults = EngineResult::query()
        ->where('course_quarter_id', $quarter->id)
        ->get();

    expect($quarter->state)->toBe(CourseQuarterState::CLOSED)
        ->and($decisionA->locked_at)->not->toBeNull()
        ->and($decisionB->locked_at)->not->toBeNull()
        ->and($engineResults)->toHaveCount(2)
        ->and($engineResults->pluck('firm_id')->sort()->values()->all())->toBe(collect([$firmA->id, $firmB->id])->sort()->values()->all());

    foreach ($engineResults as $engineResult) {
        expect($engineResult->results)->toHaveCount(125)
            ->and(array_keys($engineResult->results))->toBe(ManufacturingCFEngine::FIELD_KEYS);
    }

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('statement pages must not run the engine');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Phase 4 Workflow Course')
        ->assertSee('Q1')
        ->assertSee('Workflow Firm A')
        ->assertSee('Complete');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firmA])
        ->assertOk()
        ->assertSee('Validation status')
        ->assertSee('is_p1_rev');

    foreach ([
        QuarterFirmFinancialResults::class => 'Financial Results Overview',
        QuarterFirmIncomeStatement::class => 'Gross Revenue',
        QuarterFirmBalanceSheet::class => 'Total Assets',
        QuarterFirmCashFlowStatement::class => 'Cash Difference',
        QuarterFirmNotes::class => 'Note 6 - Commitments and Contingencies',
    ] as $component => $expectedText) {
        Livewire::actingAs($faculty)
            ->test($component, ['course' => $course, 'quarter' => $quarter, 'firm' => $firmA])
            ->assertOk()
            ->assertSee('Phase 4 Workflow Course')
            ->assertSee('Q1')
            ->assertSee('Workflow Firm A')
            ->assertSee($expectedText);
    }

    foreach ([
        QuarterFirmFinancialResults::class,
        QuarterFirmIncomeStatement::class,
        QuarterFirmBalanceSheet::class,
        QuarterFirmCashFlowStatement::class,
        QuarterFirmNotes::class,
    ] as $component) {
        Livewire::actingAs($faculty)
            ->test($component, ['course' => $course, 'quarter' => $quarter, 'firm' => $firmA])
            ->assertDontSee('is_p1_rev')
            ->assertDontSee('results&quot;');
    }

    Livewire::actingAs($studentA)
        ->test(Dashboard::class)
        ->assertOk()
        ->assertSee('Results Available')
        ->assertSee("Your firm's results have been generated.", false)
        ->assertSee(route('student.results.index'), false);

    foreach ([
        StudentFinancialResults::class => 'Results Overview',
        StudentIncomeStatement::class => 'Gross Revenue',
        StudentBalanceSheet::class => 'Total Assets',
        StudentCashFlowStatement::class => 'Cash Difference',
        StudentNotes::class => 'Note 6 - Commitments and Contingencies',
    ] as $component => $expectedText) {
        Livewire::actingAs($studentA)
            ->test($component)
            ->assertOk()
            ->assertSee('Phase 4 Workflow Course')
            ->assertSee('Q1')
            ->assertSee('Workflow Firm A')
            ->assertSee($expectedText)
            ->assertDontSee('Workflow Firm B')
            ->assertDontSee('is_p1_rev')
            ->assertDontSee('results&quot;');
    }

    $this->actingAs($studentA)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firmA]))
        ->assertForbidden();
});

it('handles missing and invalid result states without creating EngineResult rows', function () {
    $faculty = phase4WorkflowUser(RoleName::FACULTY);
    $student = phase4WorkflowUser(RoleName::STUDENT);
    $course = phase4WorkflowCourse();
    $quarter = phase4WorkflowQuarter($course, CourseQuarterState::CLOSED);
    $missingFirm = phase4WorkflowFirm($course, 1, 'Missing Result Firm');
    $invalidFirm = phase4WorkflowFirm($course, 2, 'Invalid Result Firm');
    phase4WorkflowAssignFaculty($course, $faculty);
    phase4WorkflowAssignStudent($student, $course, $missingFirm);

    EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($invalidFirm)
        ->create([
            'results' => ['is_p1_rev' => 100.0],
            'generated_at' => now(),
        ]);

    expect(EngineResult::query()->count())->toBe(1);

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Missing Result Firm')
        ->assertSee('Missing')
        ->assertSee('Invalid Result Firm')
        ->assertSee('Invalid field count');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmFinancialResults::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $missingFirm])
        ->assertSee('Financial results are not available for this firm yet.');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmIncomeStatement::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $missingFirm])
        ->assertSee('Income Statement is not available for this firm yet.');

    Livewire::actingAs($student)
        ->test(StudentFinancialResults::class)
        ->assertSee('Financial results are not available for your firm yet.');

    Livewire::actingAs($student)
        ->test(StudentIncomeStatement::class)
        ->assertSee('Income Statement is not available for your firm yet.');

    expect(EngineResult::query()->count())->toBe(1);
});
