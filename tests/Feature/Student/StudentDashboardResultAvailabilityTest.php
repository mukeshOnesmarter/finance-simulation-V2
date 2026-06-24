<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Dashboard;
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

function studentResultAvailabilityUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentResultAvailabilityScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentResultAvailabilityCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => studentResultAvailabilityScenario()->id,
        'name' => 'Result Availability Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function studentResultAvailabilityAssign(User $student, Course $course, ?Firm $firm = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Result Firm']);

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

function studentResultAvailabilityQuarter(Course $course, int $quarterNumber, CourseQuarterState $state = CourseQuarterState::CLOSED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function studentResultAvailabilityResult(CourseQuarter $quarter, Firm $firm, ?DateTimeInterface $generatedAt = null): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0),
            'generated_at' => $generatedAt ?? now(),
        ]);
}

it('shows a placeholder results message when no quarter is closed', function () {
    $student = studentResultAvailabilityUser(RoleName::STUDENT);
    $course = studentResultAvailabilityCourse();
    studentResultAvailabilityAssign($student, $course);
    studentResultAvailabilityQuarter($course, 1, CourseQuarterState::OPEN);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Results Available')
        ->assertSee('Results will appear after your faculty member closes a quarter.')
        ->assertDontSee('Your firm')
        ->assertDontSee('Results are not available for your firm yet.');
});

it('shows the latest closed quarter when one closed quarter exists', function () {
    $student = studentResultAvailabilityUser(RoleName::STUDENT);
    $course = studentResultAvailabilityCourse();
    studentResultAvailabilityAssign($student, $course);
    studentResultAvailabilityQuarter($course, 2);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Latest closed quarter')
        ->assertSee('Quarter 2');
});

it('uses the highest quarter number when multiple closed quarters exist', function () {
    $student = studentResultAvailabilityUser(RoleName::STUDENT);
    $course = studentResultAvailabilityCourse();
    studentResultAvailabilityAssign($student, $course);
    studentResultAvailabilityQuarter($course, 1);
    studentResultAvailabilityQuarter($course, 4);
    studentResultAvailabilityQuarter($course, 3);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Quarter 4')
        ->assertDontSee('Quarter 1')
        ->assertDontSee('Quarter 3');
});

it('shows generated result availability and generated at for the assigned firm', function () {
    $student = studentResultAvailabilityUser(RoleName::STUDENT);
    $course = studentResultAvailabilityCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Result Firm']);
    studentResultAvailabilityAssign($student, $course, $firm);
    $quarter = studentResultAvailabilityQuarter($course, 2);
    studentResultAvailabilityResult($quarter, $firm, now()->subDay()->setTime(14, 30));

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Quarter 2')
        ->assertSee("Your firm's results have been generated.", false)
        ->assertSee(now()->subDay()->setTime(14, 30)->format('Y-m-d H:i'))
        ->assertSee('View Income Statement')
        ->assertSee(route('student.results.income-statement'), false)
        ->assertSee('View Balance Sheet')
        ->assertSee(route('student.results.balance-sheet'), false)
        ->assertSee('View Cash Flow')
        ->assertSee(route('student.results.cash-flow'), false)
        ->assertDontSee('results&quot;');
});

it('shows not available when the assigned firm lacks an engine result', function () {
    $student = studentResultAvailabilityUser(RoleName::STUDENT);
    $course = studentResultAvailabilityCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Missing Result Firm']);
    studentResultAvailabilityAssign($student, $course, $firm);
    studentResultAvailabilityQuarter($course, 1);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Results are not available for your firm yet.')
        ->assertDontSee("Your firm's results have been generated.", false);
});

it('does not show another firm result status', function () {
    $student = studentResultAvailabilityUser(RoleName::STUDENT);
    $course = studentResultAvailabilityCourse();
    $ownFirm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Firm']);
    $otherFirm = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Other Firm']);
    studentResultAvailabilityAssign($student, $course, $ownFirm);
    $quarter = studentResultAvailabilityQuarter($course, 1);
    studentResultAvailabilityResult($quarter, $otherFirm, now()->subDay()->setTime(8, 45));

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Results are not available for your firm yet.')
        ->assertDontSee("Your firm's results have been generated.", false)
        ->assertDontSee(now()->subDay()->setTime(8, 45)->format('Y-m-d H:i'))
        ->assertDontSee('Other Firm');
});

it('does not show another course closed quarter or result status', function () {
    $student = studentResultAvailabilityUser(RoleName::STUDENT);
    $otherStudent = studentResultAvailabilityUser(RoleName::STUDENT);

    $ownCourse = studentResultAvailabilityCourse(['name' => 'Own Course']);
    $ownFirm = Firm::factory()->for($ownCourse)->create(['firm_number' => 1, 'name' => 'Own Course Firm']);
    studentResultAvailabilityAssign($student, $ownCourse, $ownFirm);

    $otherCourse = studentResultAvailabilityCourse(['name' => 'Other Course']);
    $otherFirm = Firm::factory()->for($otherCourse)->create(['firm_number' => 1, 'name' => 'Other Course Firm']);
    studentResultAvailabilityAssign($otherStudent, $otherCourse, $otherFirm);
    $otherQuarter = studentResultAvailabilityQuarter($otherCourse, 6);
    studentResultAvailabilityResult($otherQuarter, $otherFirm);

    $this->actingAs($student)
        ->get('/student/dashboard?course_id='.$otherCourse->id.'&quarter_id='.$otherQuarter->id.'&firm_id='.$otherFirm->id)
        ->assertOk()
        ->assertSee('Own Course')
        ->assertSee('Results will appear after your faculty member closes a quarter.')
        ->assertDontSee('Other Course')
        ->assertDontSee('Quarter 6')
        ->assertDontSee("Your firm's results have been generated.", false);
});

it('does not run ManufacturingCFEngine when viewing the dashboard', function () {
    $student = studentResultAvailabilityUser(RoleName::STUDENT);
    $course = studentResultAvailabilityCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Engine Firm']);
    studentResultAvailabilityAssign($student, $course, $firm);
    studentResultAvailabilityQuarter($course, 1);

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Results are not available for your firm yet.');
});

it('does not create engine result rows when viewing the dashboard', function () {
    $student = studentResultAvailabilityUser(RoleName::STUDENT);
    $course = studentResultAvailabilityCourse();
    studentResultAvailabilityAssign($student, $course);
    studentResultAvailabilityQuarter($course, 1);

    expect(EngineResult::query()->count())->toBe(0);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Results Available');

    expect(EngineResult::query()->count())->toBe(0);
});

it('does not add statement result detail routes', function () {
    expect(Route::has('student.courses.quarters.results'))->toBeFalse()
        ->and(Route::has('student.courses.quarters.statements'))->toBeFalse()
        ->and(Route::has('student.courses.quarters.certifications'))->toBeFalse()
        ->and(Route::has('student.courses.quarters.result-detail'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.statements'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.dashboard'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.certifications'))->toBeFalse();
});

it('keeps faculty-only and admin-only dashboard access denied', function (RoleName $role) {
    $user = studentResultAvailabilityUser($role);

    $this->actingAs($user)
        ->get('/student/dashboard')
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::ADMIN,
]);
