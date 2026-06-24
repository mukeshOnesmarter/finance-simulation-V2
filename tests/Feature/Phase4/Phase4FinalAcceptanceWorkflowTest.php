<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificateManagement;
use App\Livewire\Faculty\Courses\CertificationReadiness;
use App\Livewire\Faculty\Courses\QuarterFirmBalanceSheet;
use App\Livewire\Faculty\Courses\QuarterFirmCashFlowStatement;
use App\Livewire\Faculty\Courses\QuarterFirmComparison;
use App\Livewire\Faculty\Courses\QuarterFirmFinancialResults;
use App\Livewire\Faculty\Courses\QuarterFirmIncomeStatement;
use App\Livewire\Faculty\Courses\QuarterFirmNotes;
use App\Livewire\Faculty\Courses\QuarterFirmResult;
use App\Livewire\Faculty\Courses\QuarterFirmStatementPack;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Livewire\Faculty\Courses\QuarterResults;
use App\Livewire\Student\Certificates\CertificateStatus;
use App\Livewire\Student\Dashboard;
use App\Livewire\Student\Decisions\DecisionWorkspace;
use App\Livewire\Student\Results\BalanceSheet as StudentBalanceSheet;
use App\Livewire\Student\Results\CashFlowStatement as StudentCashFlowStatement;
use App\Livewire\Student\Results\FinancialResults as StudentFinancialResults;
use App\Livewire\Student\Results\IncomeStatement as StudentIncomeStatement;
use App\Livewire\Student\Results\Notes as StudentNotes;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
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

function phase4FinalWorkflowUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase4FinalWorkflowScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase4FinalWorkflowCourse(string $name = 'Phase 4 Final Acceptance Course', CourseState $state = CourseState::DEPLOYED_TO_STUDENTS): Course
{
    return Course::factory()->create([
        'scenario_id' => phase4FinalWorkflowScenario()->id,
        'name' => $name,
        'state' => $state,
    ]);
}

function phase4FinalWorkflowAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function phase4FinalWorkflowQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::LOCKED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => $state === CourseQuarterState::OPEN ? now()->subDay() : null,
        'closed_at' => $state === CourseQuarterState::CLOSED ? now() : null,
    ]);
}

function phase4FinalWorkflowFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function phase4FinalWorkflowAssignStudent(User $student, Course $course, Firm $firm): Enrollment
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

function phase4FinalWorkflowEnable(Course $course, string $code, int $quarterNumber = 1): void
{
    $category = ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->where('code', $code)
        ->firstOrFail();

    CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => $quarterNumber,
        'scenario_decision_category_id' => $category->id,
        'enabled' => true,
        'read_only' => false,
    ]);
}

function phase4FinalWorkflowSetValues(\Livewire\Features\SupportTesting\Testable $component, array $values): \Livewire\Features\SupportTesting\Testable
{
    foreach ($values as $path => $value) {
        $component->set($path, $value);
    }

    return $component;
}

function phase4FinalWorkflowSubmitStudentDecisions(User $student, Course $course, CourseQuarter $quarter, int $baseForecast, int $basePrice): void
{
    $workspace = Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Forecasting')
        ->assertSee('Pricing');

    phase4FinalWorkflowSetValues($workspace, [
        'decisionValues.forecasting.forecast_p1_r1' => $baseForecast,
        'decisionValues.forecasting.forecast_p1_r2' => $baseForecast + 5,
        'decisionValues.forecasting.forecast_p1_r3' => $baseForecast + 10,
        'decisionValues.forecasting.forecast_p2_r1' => $baseForecast + 100,
        'decisionValues.forecasting.forecast_p2_r2' => $baseForecast + 105,
        'decisionValues.forecasting.forecast_p2_r3' => $baseForecast + 110,
        'decisionValues.forecasting.forecast_confidence' => 'high',
    ])->call('saveDraft', 'forecasting')->assertHasNoErrors()
        ->call('submitDecision', 'forecasting')->assertHasNoErrors();

    phase4FinalWorkflowSetValues($workspace, [
        'decisionValues.pricing.price_p1_r1' => $basePrice,
        'decisionValues.pricing.price_p1_r2' => $basePrice,
        'decisionValues.pricing.price_p1_r3' => $basePrice,
        'decisionValues.pricing.price_p2_r1' => $basePrice + 300,
        'decisionValues.pricing.price_p2_r2' => $basePrice + 300,
        'decisionValues.pricing.price_p2_r3' => $basePrice + 300,
        'decisionValues.pricing.discount_policy' => 'moderate',
    ])->call('saveDraft', 'pricing')->assertHasNoErrors()
        ->call('submitDecision', 'pricing')->assertHasNoErrors();
}

function phase4FinalWorkflowBuildOpenFixture(): array
{
    $faculty = phase4FinalWorkflowUser(RoleName::FACULTY);
    $coFaculty = phase4FinalWorkflowUser(RoleName::FACULTY);
    $studentA = phase4FinalWorkflowUser(RoleName::STUDENT);
    $studentB = phase4FinalWorkflowUser(RoleName::STUDENT);
    $course = phase4FinalWorkflowCourse();
    $quarter = phase4FinalWorkflowQuarter($course);
    $firmA = phase4FinalWorkflowFirm($course, 1, 'Final Firm A');
    $firmB = phase4FinalWorkflowFirm($course, 2, 'Final Firm B');

    phase4FinalWorkflowAssignFaculty($course, $faculty);
    phase4FinalWorkflowAssignFaculty($course, $coFaculty, 'co');
    phase4FinalWorkflowAssignStudent($studentA, $course, $firmA);
    phase4FinalWorkflowAssignStudent($studentB, $course, $firmB);
    phase4FinalWorkflowEnable($course, 'forecasting');
    phase4FinalWorkflowEnable($course, 'pricing');

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('openNextQuarter')
        ->assertHasNoErrors();

    $course->refresh();
    $quarter->refresh();

    return compact('faculty', 'coFaculty', 'studentA', 'studentB', 'course', 'quarter', 'firmA', 'firmB');
}

function phase4FinalWorkflowBuildClosedFixture(): array
{
    $fixture = phase4FinalWorkflowBuildOpenFixture();

    phase4FinalWorkflowSubmitStudentDecisions($fixture['studentA'], $fixture['course'], $fixture['quarter'], 180, 510);
    phase4FinalWorkflowSubmitStudentDecisions($fixture['studentB'], $fixture['course'], $fixture['quarter'], 160, 490);

    Livewire::actingAs($fixture['faculty'])
        ->test(QuarterManagement::class, ['course' => $fixture['course']])
        ->call('closeCurrentQuarter')
        ->assertHasNoErrors()
        ->assertDispatched('quarter-closed');

    $fixture['course']->refresh();
    $fixture['quarter']->refresh();

    return $fixture;
}

function phase4FinalWorkflowSnapshot(): array
{
    return [
        'engine_results' => EngineResult::query()
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (EngineResult $result): array => [$result->id => [
                'results' => $result->results,
                'generated_at' => $result->generated_at?->toDateTimeString(),
                'updated_at' => $result->updated_at?->toDateTimeString(),
            ]])
            ->all(),
        'decisions' => FirmQuarterDecision::query()
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (FirmQuarterDecision $decision): array => [$decision->id => [
                'decisions' => $decision->decisions,
                'locked_at' => $decision->locked_at?->toDateTimeString(),
                'submitted_at' => $decision->submitted_at?->toDateTimeString(),
                'updated_at' => $decision->updated_at?->toDateTimeString(),
            ]])
            ->all(),
        'certificates' => Certificate::query()
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Certificate $certificate): array => [$certificate->id => [
                'status' => $certificate->status,
                'issued_at' => $certificate->issued_at?->toDateTimeString(),
                'revoked_at' => $certificate->revoked_at?->toDateTimeString(),
                'revocation_reason' => $certificate->revocation_reason,
                'updated_at' => $certificate->updated_at?->toDateTimeString(),
            ]])
            ->all(),
        'quarters' => CourseQuarter::query()
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (CourseQuarter $quarter): array => [$quarter->id => [
                'state' => $quarter->state->value,
                'opened_at' => $quarter->opened_at?->toDateTimeString(),
                'closed_at' => $quarter->closed_at?->toDateTimeString(),
                'updated_at' => $quarter->updated_at?->toDateTimeString(),
            ]])
            ->all(),
    ];
}

it('proves the full Phase 4 workflow happy path end to end', function () {
    [
        'faculty' => $faculty,
        'studentA' => $student,
        'studentB' => $otherStudent,
        'course' => $course,
        'quarter' => $quarter,
        'firmA' => $firm,
        'firmB' => $otherFirm,
    ] = phase4FinalWorkflowBuildClosedFixture();

    expect($course->state)->toBe(CourseState::ACTIVE)
        ->and($quarter->state)->toBe(CourseQuarterState::CLOSED)
        ->and(FirmQuarterDecision::query()->where('course_quarter_id', $quarter->id)->whereNull('locked_at')->count())->toBe(0);

    $engineResults = EngineResult::query()->where('course_quarter_id', $quarter->id)->get();

    expect($engineResults)->toHaveCount(2)
        ->and($engineResults->pluck('firm_id')->sort()->values()->all())->toBe(collect([$firm->id, $otherFirm->id])->sort()->values()->all());

    foreach ($engineResults as $engineResult) {
        expect($engineResult->results)->toHaveCount(125)
            ->and(array_keys($engineResult->results))->toBe(ManufacturingCFEngine::FIELD_KEYS);
    }

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('read-only Phase 4 pages must not run the engine');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Final Firm A')
        ->assertSee('Complete');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertOk()
        ->assertSee('is_p1_rev');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Final Firm A')
        ->assertSee('Final Firm B');

    foreach ([
        QuarterFirmFinancialResults::class => 'Financial Results Overview',
        QuarterFirmIncomeStatement::class => 'Net Income',
        QuarterFirmBalanceSheet::class => 'Total Assets',
        QuarterFirmCashFlowStatement::class => 'Net Cash Provided by Operating Activities',
        QuarterFirmNotes::class => 'Debt Balance',
        QuarterFirmStatementPack::class => 'Financial Statement Pack',
    ] as $component => $expectedText) {
        Livewire::actingAs($faculty)
            ->test($component, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
            ->assertOk()
            ->assertSee('Phase 4 Final Acceptance Course')
            ->assertSee('Final Firm A')
            ->assertSee($expectedText);
    }

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertOk()
        ->assertSee('Results Available')
        ->assertSee(route('student.results.index'), false);

    foreach ([
        StudentFinancialResults::class => 'Results Overview',
        StudentIncomeStatement::class => 'Net Income',
        StudentBalanceSheet::class => 'Total Assets',
        StudentCashFlowStatement::class => 'Net Cash Provided by Operating Activities',
        StudentNotes::class => 'Debt Balance',
    ] as $component => $expectedText) {
        Livewire::actingAs($student)
            ->test($component)
            ->assertOk()
            ->assertSee('Phase 4 Final Acceptance Course')
            ->assertSee('Final Firm A')
            ->assertSee($expectedText)
            ->assertDontSee('Final Firm B')
            ->assertDontSee('is_p1_rev')
            ->assertDontSee('bs_cash')
            ->assertDontSee('cf_net_income')
            ->assertDontSee('n5_balance');
    }

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Ready')
        ->assertSee('2 / 2')
        ->call('issueCertificates')
        ->assertSee('Issued 2 certificate record(s).');

    expect(Certificate::query()->count())->toBe(2);

    $certificate = Certificate::query()->where('user_id', $student->id)->firstOrFail();
    $otherCertificate = Certificate::query()->where('user_id', $otherStudent->id)->firstOrFail();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertOk()
        ->assertSee('Certificate Record Found')
        ->assertSee($certificate->certificate_number)
        ->assertSee(Certificate::STATUS_ISSUED_PENDING_GENERATION);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertOk()
        ->assertSee($certificate->certificate_number)
        ->assertSee($otherCertificate->certificate_number)
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'Final acceptance revocation check')
        ->call('revokeCertificate')
        ->assertSee('Certificate revoked successfully.');

    expect($certificate->fresh()->status)->toBe(Certificate::STATUS_REVOKED)
        ->and($otherCertificate->fresh()->status)->toBe(Certificate::STATUS_ISSUED_PENDING_GENERATION);

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee('Final acceptance revocation check');
});

it('keeps read-only result statement and certificate views free of side effects', function () {
    [
        'faculty' => $faculty,
        'studentA' => $student,
        'course' => $course,
        'quarter' => $quarter,
        'firmA' => $firm,
    ] = phase4FinalWorkflowBuildClosedFixture();

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('Issued 2 certificate record(s).');

    $before = phase4FinalWorkflowSnapshot();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('read-only Phase 4 pages must not run the engine');
        }
    });

    foreach ([
        QuarterResults::class => ['course' => $course, 'quarter' => $quarter],
        QuarterFirmComparison::class => ['course' => $course, 'quarter' => $quarter],
        QuarterFirmFinancialResults::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmResult::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmIncomeStatement::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmBalanceSheet::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmCashFlowStatement::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmNotes::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        QuarterFirmStatementPack::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $firm],
        CertificationReadiness::class => ['course' => $course],
        CertificateManagement::class => ['course' => $course],
    ] as $component => $params) {
        Livewire::actingAs($faculty)
            ->test($component, $params)
            ->assertOk();
    }

    foreach ([
        Dashboard::class,
        StudentFinancialResults::class,
        StudentIncomeStatement::class,
        StudentBalanceSheet::class,
        StudentCashFlowStatement::class,
        StudentNotes::class,
        CertificateStatus::class,
    ] as $component) {
        Livewire::actingAs($student)
            ->test($component)
            ->assertOk();
    }

    expect(phase4FinalWorkflowSnapshot())->toBe($before)
        ->and(Certificate::query()->where('status', Certificate::STATUS_REVOKED)->count())->toBe(0)
        ->and(Route::has('faculty.courses.quarters.rerun-engine'))->toBeFalse();
});

