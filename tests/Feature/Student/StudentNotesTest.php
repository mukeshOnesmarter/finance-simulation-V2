<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Dashboard;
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

function studentNotesUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentNotesScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentNotesCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => studentNotesScenario()->id,
        'name' => 'Student Notes Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function studentNotesAssign(User $student, Course $course, ?Firm $firm = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Student Notes Firm']);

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

function studentNotesQuarter(Course $course, int $quarterNumber = 1, CourseQuarterState $state = CourseQuarterState::CLOSED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function studentNotesPayload(): array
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

function studentNotesResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => studentNotesPayload(),
            'generated_at' => now()->subDay()->setTime(11, 45),
        ]);
}

it('allows a student with an EngineResult to view their own notes', function () {
    $student = studentNotesUser(RoleName::STUDENT);
    $course = studentNotesCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Notes Firm']);
    studentNotesAssign($student, $course, $firm);
    $quarter = studentNotesQuarter($course, 2);
    studentNotesResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(Notes::class)
        ->assertOk()
        ->assertSee('Student Notes Course')
        ->assertSee('Q2')
        ->assertSee('Own Notes Firm')
        ->assertSee(now()->subDay()->setTime(11, 45)->format('Y-m-d H:i'))
        ->assertSee("These notes are generated from your firm's submitted decisions.", false)
        ->assertSee('Note 2 - Revenue Disaggregation and Rebates')
        ->assertSee('1,000.00');
});

it('shows the latest closed quarter that has a result for the assigned firm', function () {
    $student = studentNotesUser(RoleName::STUDENT);
    $course = studentNotesCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Latest Notes Firm']);
    studentNotesAssign($student, $course, $firm);
    $olderQuarter = studentNotesQuarter($course, 1);
    $latestQuarter = studentNotesQuarter($course, 4);
    studentNotesResult($olderQuarter, $firm);
    studentNotesResult($latestQuarter, $firm);

    Livewire::actingAs($student)
        ->test(Notes::class)
        ->assertSee('Q4')
        ->assertDontSee('Q1');
});

it('shows safe unavailable and missing-result states', function () {
    $student = studentNotesUser(RoleName::STUDENT);
    $course = studentNotesCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Missing Notes Firm']);
    studentNotesAssign($student, $course, $firm);

    Livewire::actingAs($student)
        ->test(Notes::class)
        ->assertSee('Notes are not available until a quarter is closed.');

    studentNotesQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(Notes::class)
        ->assertSee('Notes are not available for your firm yet.')
        ->assertSee('Results are not available for your firm yet.');
});

it('does not show another firm notes', function () {
    $student = studentNotesUser(RoleName::STUDENT);
    $course = studentNotesCourse();
    $ownFirm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Notes Firm']);
    $otherFirm = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Other Notes Firm']);
    studentNotesAssign($student, $course, $ownFirm);
    $quarter = studentNotesQuarter($course, 1);
    studentNotesResult($quarter, $otherFirm);

    Livewire::actingAs($student)
        ->test(Notes::class)
        ->assertSee('Own Notes Firm')
        ->assertSee('Notes are not available for your firm yet.')
        ->assertDontSee('Other Notes Firm')
        ->assertDontSee('1,000.00');
});

it('does not allow query parameters to influence course or firm scope', function () {
    $student = studentNotesUser(RoleName::STUDENT);
    $otherStudent = studentNotesUser(RoleName::STUDENT);
    $ownCourse = studentNotesCourse(['name' => 'Own Notes Course']);
    $ownFirm = Firm::factory()->for($ownCourse)->create(['firm_number' => 1, 'name' => 'Own Scoped Notes Firm']);
    studentNotesAssign($student, $ownCourse, $ownFirm);

    $otherCourse = studentNotesCourse(['name' => 'Other Notes Course']);
    $otherFirm = Firm::factory()->for($otherCourse)->create(['firm_number' => 1, 'name' => 'Other Scoped Notes Firm']);
    studentNotesAssign($otherStudent, $otherCourse, $otherFirm);
    $otherQuarter = studentNotesQuarter($otherCourse, 5);
    studentNotesResult($otherQuarter, $otherFirm);

    $this->actingAs($student)
        ->get(route('student.results.notes', [
            'course_id' => $otherCourse->id,
            'quarter_id' => $otherQuarter->id,
            'firm_id' => $otherFirm->id,
        ]))
        ->assertOk()
        ->assertSee('Own Notes Course')
        ->assertSee('Own Scoped Notes Firm')
        ->assertSee('Not available')
        ->assertDontSee('Other Notes Course')
        ->assertDontSee('Other Scoped Notes Firm');
});

it('denies faculty-only and admin-only users', function (RoleName $role) {
    $user = studentNotesUser($role);

    $this->actingAs($user)
        ->get(route('student.results.notes'))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::ADMIN,
]);

it('links from the dashboard only when the student firm has a result', function () {
    $student = studentNotesUser(RoleName::STUDENT);
    $course = studentNotesCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Dashboard Notes Firm']);
    studentNotesAssign($student, $course, $firm);
    $quarter = studentNotesQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertDontSee('View Notes')
        ->assertDontSee(route('student.results.notes'), false);

    studentNotesResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('View Notes')
        ->assertSee(route('student.results.notes'), false);
});

it('does not render raw json to students', function () {
    $student = studentNotesUser(RoleName::STUDENT);
    $course = studentNotesCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Raw Notes Firm']);
    studentNotesAssign($student, $course, $firm);
    $quarter = studentNotesQuarter($course, 1);
    studentNotesResult($quarter, $firm);

    Livewire::actingAs($student)
        ->test(Notes::class)
        ->assertSee('Note 6 - Commitments and Contingencies')
        ->assertDontSee('n2_r1_p1')
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('999,999.00')
        ->assertDontSee('results&quot;');
});

it('does not run ManufacturingCFEngine when viewing student notes', function () {
    $student = studentNotesUser(RoleName::STUDENT);
    $course = studentNotesCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Engine Notes Firm']);
    studentNotesAssign($student, $course, $firm);
    $quarter = studentNotesQuarter($course, 1);
    studentNotesResult($quarter, $firm);

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($student)
        ->test(Notes::class)
        ->assertSee('Note 6 - Commitments and Contingencies');
});

it('does not create or modify engine results when viewing student notes', function () {
    $student = studentNotesUser(RoleName::STUDENT);
    $course = studentNotesCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Mutate Notes Firm']);
    studentNotesAssign($student, $course, $firm);
    $quarter = studentNotesQuarter($course, 1);
    $engineResult = studentNotesResult($quarter, $firm);
    $originalPayload = $engineResult->results;
    $originalGeneratedAt = $engineResult->generated_at;

    Livewire::actingAs($student)
        ->test(Notes::class)
        ->assertSee('Note 6 - Commitments and Contingencies');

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
        ->and(Route::has('student.courses.quarters.firms.result'))->toBeFalse()
        ->and(Route::has('student.results.certification'))->toBeFalse();
});
