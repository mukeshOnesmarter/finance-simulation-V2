<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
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
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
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

function task101PolishUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function task101PolishScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function task101PolishCourse(string $name = 'Batch 5 Polish Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => task101PolishScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function task101PolishAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function task101PolishQuarter(Course $course, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(3),
        'closed_at' => now()->subDay(),
    ]);
}

function task101PolishFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function task101PolishPayload(array $overrides = []): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), $overrides);
}

function task101PolishResult(CourseQuarter $quarter, Firm $firm, array $overrides = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => task101PolishPayload($overrides),
            'generated_at' => now()->subDay()->setTime(10, 0),
        ]);
}

function task101PolishDecision(CourseQuarter $quarter, Firm $firm): FirmQuarterDecision
{
    return FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => 'forecasting',
            'decisions' => ['forecast_p1_r1' => 120, 'forecast_confidence' => 'high'],
            'submitted_at' => now()->subDays(2),
            'locked_at' => now()->subDay(),
        ]);
}

function task101PolishFixture(): array
{
    $faculty = task101PolishUser(RoleName::FACULTY);
    $course = task101PolishCourse();
    $quarter = task101PolishQuarter($course);
    $highFirm = task101PolishFirm($course, 1, 'High Net Firm');
    $lowFirm = task101PolishFirm($course, 2, 'Low Net Firm');
    $missingFirm = task101PolishFirm($course, 3, 'Missing Firm');

    task101PolishAssignFaculty($course, $faculty);

    $highResult = task101PolishResult($quarter, $highFirm, [
        'is_p1_rev' => 2000.0,
        'is_p2_rev' => 500.0,
        'is_returns' => 100.0,
        'is_rebates' => 50.0,
        'is_raw_mat' => 300.0,
        'is_labor' => 100.0,
        'is_overhead' => 150.0,
        'is_end_inv' => 50.0,
        'is_marketing' => 100.0,
        'is_admin' => 100.0,
        'is_interest' => 25.0,
        'is_tax' => 75.0,
        'bs_cash' => 1200.0,
        'bs_ar' => 100.0,
        'bs_inventory' => 200.0,
        'bs_ppe_gross' => 1000.0,
        'bs_accum_depr' => 200.0,
        'bs_common' => 500.0,
        'bs_retained' => 300.0,
        'bs_curr_ni' => 1550.0,
        'n2_r1_p1' => 100.0,
        'n2_r1_p2' => 120.0,
        'n3_raw_mat' => 75.0,
        'n4_mfg_gross' => 1000.0,
        'n5_balance' => 400.0,
        'n5_cov_curr' => 3.25,
        'n5_cov_de' => 0.45,
        'n6_supplier' => 80.0,
        'cf_net_income' => 1550.0,
        'cf_depr' => 50.0,
        'cf_ar_chg' => 25.0,
        'cf_ap_chg' => 10.0,
    ]);

    $lowResult = task101PolishResult($quarter, $lowFirm, [
        'is_p1_rev' => 500.0,
        'is_admin' => 100.0,
        'is_tax' => 50.0,
        'bs_cash' => 250.0,
        'bs_common' => 200.0,
        'bs_curr_ni' => 350.0,
        'n5_balance' => 100.0,
        'cf_net_income' => 350.0,
    ]);

    $highDecision = task101PolishDecision($quarter, $highFirm);
    $lowDecision = task101PolishDecision($quarter, $lowFirm);

    return compact('faculty', 'course', 'quarter', 'highFirm', 'lowFirm', 'missingFirm', 'highResult', 'lowResult', 'highDecision', 'lowDecision');
}

it('covers the faculty comparison to statement pack workflow', function () {
    [
        'faculty' => $faculty,
        'course' => $course,
        'quarter' => $quarter,
        'highFirm' => $highFirm,
        'lowFirm' => $lowFirm,
        'missingFirm' => $missingFirm,
    ] = task101PolishFixture();

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Batch 5 Polish Course')
        ->assertSee('Q1')
        ->assertSee('Compare firms')
        ->assertSee('High Net Firm')
        ->assertSee('Low Net Firm')
        ->assertSee('Missing Firm');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('High Net Firm')
        ->assertSee('Low Net Firm')
        ->assertSee('Missing Firm')
        ->assertSee('Complete')
        ->assertSee('Missing')
        ->assertSeeInOrder(['High Net Firm', 'Low Net Firm', 'Missing Firm'])
        ->assertSee(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.notes', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.result', [$course, $quarter, $highFirm]), false)
        ->assertDontSee(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $missingFirm]), false)
        ->assertDontSee(route('faculty.courses.quarters.firms.result', [$course, $quarter, $missingFirm]), false);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmFinancialResults::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $highFirm])
        ->assertOk()
        ->assertSee('Financial Results Overview')
        ->assertSee('High Net Firm')
        ->assertSee(route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.notes', [$course, $quarter, $highFirm]), false)
        ->assertSee(route('faculty.courses.quarters.firms.statement-pack', [$course, $quarter, $highFirm]), false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $highFirm]))
        ->assertOk()
        ->assertSee(route('faculty.courses.quarters.firms.result', [$course, $quarter, $highFirm]), false);

    foreach ([
        QuarterFirmIncomeStatement::class => 'Net Income',
        QuarterFirmBalanceSheet::class => 'Total Assets',
        QuarterFirmCashFlowStatement::class => 'Net Cash Provided by Operating Activities',
        QuarterFirmNotes::class => 'Debt Balance',
    ] as $component => $expectedText) {
        Livewire::actingAs($faculty)
            ->test($component, ['course' => $course, 'quarter' => $quarter, 'firm' => $highFirm])
            ->assertOk()
            ->assertSee('Batch 5 Polish Course')
            ->assertSee('Q1')
            ->assertSee('High Net Firm')
            ->assertSee($expectedText);
    }

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $highFirm])
        ->assertOk()
        ->assertSee('Financial Statement Pack')
        ->assertSee('Income Statement')
        ->assertSee('Balance Sheet')
        ->assertSee('Cash Flow Statement')
        ->assertSee('Notes')
        ->assertSee('Print Statement Pack')
        ->assertSee('window.print()', false)
        ->assertDontSee('.pdf')
        ->assertDontSee('Download PDF')
        ->assertDontSee('Export');
});

it('keeps faculty result polish pages read-only without side effects', function () {
    [
        'faculty' => $faculty,
        'course' => $course,
        'quarter' => $quarter,
        'highFirm' => $highFirm,
        'highResult' => $highResult,
        'lowResult' => $lowResult,
        'highDecision' => $highDecision,
        'lowDecision' => $lowDecision,
    ] = task101PolishFixture();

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
            throw new RuntimeException('read-only result polish pages must not run the engine');
        }
    });

    foreach ([
        QuarterResults::class => ['course' => $course, 'quarter' => $quarter],
        QuarterFirmComparison::class => ['course' => $course, 'quarter' => $quarter],
        QuarterFirmFinancialResults::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $highFirm],
        QuarterFirmResult::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $highFirm],
        QuarterFirmIncomeStatement::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $highFirm],
        QuarterFirmBalanceSheet::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $highFirm],
        QuarterFirmCashFlowStatement::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $highFirm],
        QuarterFirmNotes::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $highFirm],
        QuarterFirmStatementPack::class => ['course' => $course, 'quarter' => $quarter, 'firm' => $highFirm],
    ] as $component => $params) {
        Livewire::actingAs($faculty)
            ->test($component, $params)
            ->assertOk();
    }

    $highResult->refresh();
    $lowResult->refresh();
    $highDecision->refresh();
    $lowDecision->refresh();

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

    expect(EngineResult::query()->count())->toBe($originalResultCount)
        ->and($currentResults)->toBe($originalResults)
        ->and($currentDecisions)->toBe($originalDecisions);
});
