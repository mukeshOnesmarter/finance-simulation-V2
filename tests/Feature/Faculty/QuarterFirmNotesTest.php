<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmNotes;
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
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function facultyNotesUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyNotesScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyNotesCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyNotesScenario()->id,
        'name' => 'Notes Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function facultyNotesAssign(Course $course, User $faculty, string $role = 'primary'): void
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

function facultyNotesQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function facultyNotesFirm(Course $course, int $firmNumber = 1, string $name = 'Notes Firm'): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function facultyNotesPayload(): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), [
        'n2_r1_p1' => 1000.0,
        'n2_r1_p2' => 110.0,
        'n2_r2_p1' => 120.0,
        'n2_r2_p2' => 130.0,
        'n2_r3_p1' => 140.0,
        'n2_r3_p2' => 150.0,
        'n2_rebate_open' => 20.0,
        'n2_rebate_added' => 30.0,
        'n2_rebate_paid' => 15.0,
        'n3_raw_mat' => 44.0,
        'n3_wip' => 50.0,
        'n3_fg' => 60.0,
        'n3_in_transit' => 70.0,
        'n3_lifo_res' => 8.0,
        'n3_lifo_chg' => 3.0,
        'n3_overhead' => 90.0,
        'n4_mfg_gross' => 200.0,
        'n4_mfg_depr' => 25.0,
        'n4_mfg_net' => 175.0,
        'n4_tech_gross' => 80.0,
        'n4_tech_depr' => 10.0,
        'n4_tech_net' => 70.0,
        'n4_dc_gross' => 60.0,
        'n4_dc_depr' => 5.0,
        'n4_dc_net' => 55.0,
        'n4_cwip' => 12.0,
        'n4_disposal_nbv' => 7.0,
        'n4_disposal_proc' => 9.0,
        'n4_disposal_gain' => 2.0,
        'n4_util_rate' => 0.86,
        'n5_balance' => 333.0,
        'n5_rate' => 0.08,
        'n5_limit' => 500.0,
        'n5_auto_draw' => 22.0,
        'n5_draw_rate' => 0.12,
        'n5_mat_y1' => 35.0,
        'n5_mat_y2' => 45.0,
        'n5_mat_beyond' => 220.0,
        'n5_cov_curr' => 1.5,
        'n5_cov_de' => 2.5,
        'n5_cov_margin' => 0.3,
        'n5_cov_interest' => 4.2,
        'n5_cov_cash' => 75.0,
        'n5_int_recon' => 18.0,
        'n6_supplier' => 222.0,
        'n6_po_fob' => 80.0,
        'n6_lease' => 70.0,
        'n6_war_open' => 10.0,
        'n6_war_exp' => 25.0,
        'n6_war_paid' => 8.0,
        'n6_sl_open' => 11.0,
        'n6_sl_exp' => 24.0,
        'n6_sl_paid' => 9.0,
        'n6_exc_open' => 12.0,
        'n6_exc_acc' => 23.0,
        'n6_exc_paid' => 10.0,
        'is_p1_rev' => 999999.0,
    ]);
}

function facultyNotesResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => facultyNotesPayload(),
            'generated_at' => now()->subDay()->setTime(9, 15),
        ]);
}

function facultyNotesSetup(string $role = 'primary'): array
{
    $faculty = facultyNotesUser(RoleName::FACULTY);
    $course = facultyNotesCourse();
    $quarter = facultyNotesQuarter($course);
    $firm = facultyNotesFirm($course);
    $engineResult = facultyNotesResult($quarter, $firm);
    facultyNotesAssign($course, $faculty, $role);

    return compact('faculty', 'course', 'quarter', 'firm', 'engineResult');
}

it('allows assigned faculty and co-faculty to view notes', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyNotesSetup($role);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmNotes::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertOk()
        ->assertSee('Notes Course')
        ->assertSee('Q1')
        ->assertSee('Notes Firm')
        ->assertSee(now()->subDay()->setTime(9, 15)->format('Y-m-d H:i'))
        ->assertSee('Note 2 - Revenue Disaggregation and Rebates');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = facultyNotesUser($role);
    ['course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyNotesSetup();

    $this->actingAs($user)
        ->get(route('faculty.courses.quarters.firms.notes', [$course, $quarter, $firm]))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('denies wrong course quarter and firm combinations', function (string $mismatch) {
    $faculty = facultyNotesUser(RoleName::FACULTY);
    $course = facultyNotesCourse();
    $quarter = facultyNotesQuarter($course);
    $firm = facultyNotesFirm($course);
    facultyNotesAssign($course, $faculty);

    $otherCourse = facultyNotesCourse();
    $otherQuarter = facultyNotesQuarter($otherCourse);
    $otherFirm = facultyNotesFirm($otherCourse);

    $params = $mismatch === 'quarter'
        ? ['course' => $course, 'quarter' => $otherQuarter, 'firm' => $firm]
        : ['course' => $course, 'quarter' => $quarter, 'firm' => $otherFirm];

    Livewire::actingAs($faculty)
        ->test(QuarterFirmNotes::class, $params)
        ->assertForbidden();
})->with(['quarter', 'firm']);

it('shows safe unavailable states for non-closed quarters and missing results', function () {
    $faculty = facultyNotesUser(RoleName::FACULTY);
    $course = facultyNotesCourse();
    $openQuarter = facultyNotesQuarter($course, CourseQuarterState::OPEN);
    $closedQuarter = facultyNotesQuarter($course, CourseQuarterState::CLOSED, 2);
    $firm = facultyNotesFirm($course);
    facultyNotesAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmNotes::class, ['course' => $course, 'quarter' => $openQuarter, 'firm' => $firm])
        ->assertSee('Notes are not available until the quarter is closed.')
        ->assertDontSee('Note 2 - Revenue Disaggregation and Rebates');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmNotes::class, ['course' => $course, 'quarter' => $closedQuarter, 'firm' => $firm])
        ->assertSee('Notes are not available for this firm yet.')
        ->assertDontSee('Note 2 - Revenue Disaggregation and Rebates');
});

it('renders Notes 2 through 6 sample values without raw json keys', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyNotesSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmNotes::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Note 2 - Revenue Disaggregation and Rebates')
        ->assertSee('Note 3 - Inventory')
        ->assertSee('Note 4 - PP&amp;E', false)
        ->assertSee('Note 5 - Debt and Covenants')
        ->assertSee('Note 6 - Commitments and Contingencies')
        ->assertSee('R1 P1 Revenue')
        ->assertSee('1,000.00')
        ->assertSee('Raw Materials')
        ->assertSee('44.00')
        ->assertSee('Utilization Rate')
        ->assertSee('0.86')
        ->assertSee('Debt Balance')
        ->assertSee('333.00')
        ->assertSee('Supplier Commitments')
        ->assertSee('222.00')
        ->assertDontSee('n2_r1_p1')
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('999,999.00');
});

it('does not run ManufacturingCFEngine when viewing notes', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyNotesSetup();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterFirmNotes::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Note 6 - Commitments and Contingencies');
});

it('does not create or modify engine result rows when viewing notes', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'engineResult' => $engineResult] = facultyNotesSetup();
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;

    Livewire::actingAs($faculty)
        ->test(QuarterFirmNotes::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Note 6 - Commitments and Contingencies');

    $engineResult->refresh();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($engineResult->results)->toBe($originalPayload)
        ->and($engineResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue();
});

it('links to notes from the raw result detail page', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = facultyNotesSetup();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]))
        ->assertOk()
        ->assertSee('View Notes')
        ->assertSee(route('faculty.courses.quarters.firms.notes', [$course, $quarter, $firm]), false);
});
