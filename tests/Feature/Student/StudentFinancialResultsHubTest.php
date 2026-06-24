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
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function studentResultsHubUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentResultsHubScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentResultsHubCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => studentResultsHubScenario()->id,
        'name' => 'Student Results Hub Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function studentResultsHubAssign(User $student, Course $course, ?Firm $firm = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Student Hub Firm']);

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

function studentResultsHubQuarter(Course $course, int $quarterNumber = 1, CourseQuarterState $state = CourseQuarterState::CLOSED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function studentResultsHubPayload(): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), [
        'is_p1_rev' => 1000.0,
        'bs_cash' => 500.0,
        'cf_net_income' => 50.0,
        'n5_balance' => 75.0,
    ]);
}

function studentResultsHubResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => studentResultsHubPayload(),
            'generated_at' => now()->subDay()->setTime(12, 15),
        ]);
}

it('allows a student with an EngineResult to view their own financial results hub', function () {
    $student = studentResultsHubUser(RoleName::STUDENT);
    $course = studentResultsHubCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Hub Firm']);
    studentResultsHubAssign($student, $course, $firm);
    $quarter = studentResultsHubQuarter($course, 2);
    studentResultsHubResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(FinancialResults::class)
        ->assertOk()
        ->assertSee('Student Results Hub Course')
        ->assertSee('Q2')
        ->assertSee('Own Hub Firm')
        ->assertSee(now()->subDay()->setTime(12, 15)->format('Y-m-d H:i'))
        ->assertSee("These statements are generated from your firm's submitted decisions.", false)
        ->assertSee('Income Statement')
        ->assertSee('Balance Sheet')
        ->assertSee('Cash Flow Statement')
        ->assertSee('Notes');
});

it('shows latest closed quarter with own firm result and safe unavailable states', function () {
    $student = studentResultsHubUser(RoleName::STUDENT);
    $course = studentResultsHubCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Latest Hub Firm']);
    studentResultsHubAssign($student, $course, $firm);

    Livewire::actingAs($student)
        ->test(FinancialResults::class)
        ->assertSee('Financial results are not available until a quarter is closed.');

    $missingQuarter = studentResultsHubQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(FinancialResults::class)
        ->assertSee('Financial results are not available for your firm yet.');

    $latestQuarter = studentResultsHubQuarter($course, 4);
    studentResultsHubResult($missingQuarter, $firm);
    studentResultsHubResult($latestQuarter, $firm);

    Livewire::actingAs($student)
        ->test(FinancialResults::class)
        ->assertSee('Q4')
        ->assertDontSee('Q1');
});

it('does not show another firm financial results and ignores query parameters', function () {
    $student = studentResultsHubUser(RoleName::STUDENT);
    $otherStudent = studentResultsHubUser(RoleName::STUDENT);
    $ownCourse = studentResultsHubCourse(['name' => 'Own Hub Course']);
    $ownFirm = Firm::factory()->for($ownCourse)->create(['firm_number' => 1, 'name' => 'Own Scoped Hub Firm']);
    $otherFirmSameCourse = Firm::factory()->for($ownCourse)->create(['firm_number' => 2, 'name' => 'Other Same Course Hub Firm']);
    studentResultsHubAssign($student, $ownCourse, $ownFirm);
    $ownQuarter = studentResultsHubQuarter($ownCourse, 1);
    studentResultsHubResult($ownQuarter, $otherFirmSameCourse);

    Livewire::actingAs($student)
        ->test(FinancialResults::class)
        ->assertSee('Own Scoped Hub Firm')
        ->assertSee('Financial results are not available for your firm yet.')
        ->assertDontSee('Other Same Course Hub Firm');

    $otherCourse = studentResultsHubCourse(['name' => 'Other Hub Course']);
    $otherFirm = Firm::factory()->for($otherCourse)->create(['firm_number' => 1, 'name' => 'Other Scoped Hub Firm']);
    studentResultsHubAssign($otherStudent, $otherCourse, $otherFirm);
    $otherQuarter = studentResultsHubQuarter($otherCourse, 5);
    studentResultsHubResult($otherQuarter, $otherFirm);

    $this->actingAs($student)
        ->get(route('student.results.index', [
            'course_id' => $otherCourse->id,
            'quarter_id' => $otherQuarter->id,
            'firm_id' => $otherFirm->id,
        ]))
        ->assertOk()
        ->assertSee('Own Hub Course')
        ->assertSee('Own Scoped Hub Firm')
        ->assertDontSee('Other Hub Course')
        ->assertDontSee('Other Scoped Hub Firm');
});

it('denies faculty-only and admin-only users', function (RoleName $role) {
    $user = studentResultsHubUser($role);

    $this->actingAs($user)
        ->get(route('student.results.index'))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::ADMIN]);

it('links from the dashboard only when the student firm has a result', function () {
    $student = studentResultsHubUser(RoleName::STUDENT);
    $course = studentResultsHubCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Dashboard Hub Firm']);
    studentResultsHubAssign($student, $course, $firm);
    $quarter = studentResultsHubQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertDontSee('View Financial Results')
        ->assertDontSee(route('student.results.index'), false);

    studentResultsHubResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('View Financial Results')
        ->assertSee(route('student.results.index'), false);
});

it('renders statement navigation on existing student statement pages without raw json links', function (string $component, string $activeText) {
    $student = studentResultsHubUser(RoleName::STUDENT);
    $course = studentResultsHubCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Nav Hub Firm']);
    studentResultsHubAssign($student, $course, $firm);
    $quarter = studentResultsHubQuarter($course, 1);
    studentResultsHubResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test($component)
        ->assertSee('Results Overview')
        ->assertSee('Income Statement')
        ->assertSee('Balance Sheet')
        ->assertSee('Cash Flow Statement')
        ->assertSee('Notes')
        ->assertSee($activeText)
        ->assertDontSee('raw result')
        ->assertDontSee('Engine Result Detail');
})->with([
    [IncomeStatement::class, 'Gross Revenue'],
    [BalanceSheet::class, 'Total Assets'],
    [CashFlowStatement::class, 'Cash Difference'],
    [Notes::class, 'Note 6 - Commitments and Contingencies'],
]);

it('does not run ManufacturingCFEngine or mutate EngineResult rows when viewing the student hub', function () {
    $student = studentResultsHubUser(RoleName::STUDENT);
    $course = studentResultsHubCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Mutate Hub Firm']);
    studentResultsHubAssign($student, $course, $firm);
    $quarter = studentResultsHubQuarter($course, 1);
    $engineResult = studentResultsHubResult($quarter, $firm);
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($student)
        ->test(FinancialResults::class)
        ->assertSee('Results Overview');

    $engineResult->refresh();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($engineResult->results)->toBe($originalPayload)
        ->and($engineResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue()
        ->and(Route::has('student.results.certification'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.certification'))->toBeFalse();
});
