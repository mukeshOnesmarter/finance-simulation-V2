<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmFinancialResults;
use App\Livewire\Faculty\Courses\QuarterFirmStatementPack;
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
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function facultyStatementPackUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyStatementPackScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyStatementPackCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyStatementPackScenario()->id,
        'name' => 'Statement Pack Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function facultyStatementPackAssign(Course $course, User $faculty, string $role = 'primary'): void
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

function facultyStatementPackQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function facultyStatementPackFirm(Course $course, int $firmNumber = 1, string $name = 'Statement Pack Firm'): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function facultyStatementPackPayload(): array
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
        'bs_ap' => 120.0,
        'bs_ltd' => 300.0,
        'bs_common' => 500.0,
        'bs_retained' => 200.0,
        'bs_curr_ni' => 460.0,
        'cf_net_income' => 460.0,
        'cf_depr' => 40.0,
        'cf_ar_chg' => 25.0,
        'cf_ap_chg' => 15.0,
        'bs_cash' => 900.0,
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
    ]);
}

function facultyStatementPackResult(CourseQuarter $quarter, Firm $firm, ?User $generatedBy = null): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => facultyStatementPackPayload(),
            'generated_at' => now()->subDay()->setTime(9, 15),
            'generated_by_user_id' => $generatedBy?->id,
        ]);
}

function facultyStatementPackSetup(string $role = 'primary'): array
{
    $faculty = facultyStatementPackUser(RoleName::FACULTY);
    $generator = facultyStatementPackUser(RoleName::FACULTY);
    $course = facultyStatementPackCourse();
    $quarter = facultyStatementPackQuarter($course);
    $firm = facultyStatementPackFirm($course);
    $engineResult = facultyStatementPackResult($quarter, $firm, $generator);
    facultyStatementPackAssign($course, $faculty, $role);

    return compact('faculty', 'generator', 'course', 'quarter', 'firm', 'engineResult');
}

it('allows assigned faculty and co-faculty to view statement packs', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyStatementPackSetup($role);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertOk()
        ->assertSee('FLEXEE / Corporate Finance')
        ->assertSee('Financial Statement Pack')
        ->assertSee('Statement Pack Course')
        ->assertSee('Q1')
        ->assertSee('Statement Pack Firm');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = facultyStatementPackUser($role);
    ['course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyStatementPackSetup();

    $this->actingAs($user)
        ->get(route('faculty.courses.quarters.firms.statement-pack', [$course, $quarter, $firm]))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('denies wrong course quarter and firm combinations', function (string $mismatch) {
    $faculty = facultyStatementPackUser(RoleName::FACULTY);
    $course = facultyStatementPackCourse();
    $quarter = facultyStatementPackQuarter($course);
    $firm = facultyStatementPackFirm($course);
    facultyStatementPackAssign($course, $faculty);

    $otherCourse = facultyStatementPackCourse();
    $otherQuarter = facultyStatementPackQuarter($otherCourse);
    $otherFirm = facultyStatementPackFirm($otherCourse);

    $params = $mismatch === 'quarter'
        ? ['course' => $course, 'quarter' => $otherQuarter, 'firm' => $firm]
        : ['course' => $course, 'quarter' => $quarter, 'firm' => $otherFirm];

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, $params)
        ->assertForbidden();
})->with(['quarter', 'firm']);

it('shows safe unavailable states for non-closed quarters and missing results', function () {
    $faculty = facultyStatementPackUser(RoleName::FACULTY);
    $course = facultyStatementPackCourse();
    $openQuarter = facultyStatementPackQuarter($course, CourseQuarterState::OPEN);
    $closedQuarter = facultyStatementPackQuarter($course, CourseQuarterState::CLOSED, 2);
    $firm = facultyStatementPackFirm($course);
    facultyStatementPackAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $openQuarter, 'firm' => $firm])
        ->assertSee('Statement pack is not available until the quarter is closed.')
        ->assertDontSee('Net Income');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $closedQuarter, 'firm' => $firm])
        ->assertSee('Statement pack is not available for this firm yet.')
        ->assertDontSee('Net Income');
});

it('renders statement context all sections representative line items and print action', function () {
    ['faculty' => $faculty, 'generator' => $generator, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyStatementPackSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Statement Pack Course')
        ->assertSee($course->institution->name)
        ->assertSee('Q1')
        ->assertSee('Statement Pack Firm')
        ->assertSee(now()->subDay()->setTime(9, 15)->format('Y-m-d H:i'))
        ->assertSee($generator->name)
        ->assertSee('Income Statement')
        ->assertSee('Balance Sheet')
        ->assertSee('Cash Flow Statement')
        ->assertSee('Notes')
        ->assertSee('Net Income')
        ->assertSee('460.00')
        ->assertSee('Total Assets')
        ->assertSee('2,100.00')
        ->assertSee('Net Cash Provided by Operating Activities')
        ->assertSee('490.00')
        ->assertSee('Debt Balance')
        ->assertSee('Revenue Disaggregation')
        ->assertSee('Print Statement Pack')
        ->assertSee('window.print()', false);
});

it('does not render raw json keys', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyStatementPackSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('bs_cash')
        ->assertDontSee('cf_net_income')
        ->assertDontSee('n5_balance');
});

it('does not run ManufacturingCFEngine or mutate EngineResult rows when viewing statement pack', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'engineResult' => $engineResult] = facultyStatementPackSetup();
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;
    $originalCount = EngineResult::query()->count();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Financial Statement Pack');

    $engineResult->refresh();

    expect(EngineResult::query()->count())->toBe($originalCount)
        ->and($engineResult->results)->toBe($originalPayload)
        ->and($engineResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue();
});

it('links from financial results hub and raw result detail', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyStatementPackSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmFinancialResults::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Print Statement Pack')
        ->assertSee(route('faculty.courses.quarters.firms.statement-pack', [$course, $quarter, $firm]), false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]))
        ->assertOk()
        ->assertSee('Print Statement Pack')
        ->assertSee(route('faculty.courses.quarters.firms.statement-pack', [$course, $quarter, $firm]), false);
});

it('adds no student statement pack pdf export or certification routes', function () {
    expect(Route::has('faculty.courses.quarters.firms.statement-pack'))->toBeTrue()
        ->and(Route::has('student.results.statement-pack'))->toBeFalse()
        ->and(Route::has('student.results.print'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.statement-pack.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.statement-pack.export'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.statement-pack.certification'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.certification'))->toBeFalse()
        ->and(Route::has('student.results.certification'))->toBeFalse();
});
