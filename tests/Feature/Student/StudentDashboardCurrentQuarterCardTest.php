<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Dashboard;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function studentDashboardQuarterCardUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentDashboardQuarterCardScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentDashboardQuarterCardCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => studentDashboardQuarterCardScenario()->id,
        'name' => 'Current Quarter Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function studentDashboardQuarterCardAssign(User $student, Course $course, ?Firm $firm = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Current Quarter Firm']);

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

function studentDashboardQuarterCardQuarter(Course $course, int $quarterNumber, CourseQuarterState $state = CourseQuarterState::OPEN): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
    ]);
}

function studentDashboardQuarterCardTableCount(string $table): int
{
    return Schema::hasTable($table) ? DB::table($table)->count() : 0;
}

it('shows the current quarter decisions card when an open quarter exists', function () {
    $student = studentDashboardQuarterCardUser(RoleName::STUDENT);
    $course = studentDashboardQuarterCardCourse(['name' => 'Open Quarter Course']);
    studentDashboardQuarterCardAssign($student, $course);
    $quarter = studentDashboardQuarterCardQuarter($course, 2);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Current Quarter Decisions')
        ->assertSee('Quarter 2')
        ->assertSee('Open Decisions')
        ->assertSee(route('student.courses.quarters.decisions', [$course, $quarter]));
});

it('shows a waiting message when no open quarter exists', function () {
    $student = studentDashboardQuarterCardUser(RoleName::STUDENT);
    $course = studentDashboardQuarterCardCourse();
    studentDashboardQuarterCardAssign($student, $course);
    studentDashboardQuarterCardQuarter($course, 1, CourseQuarterState::LOCKED);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Current Quarter Decisions')
        ->assertSee('Waiting for faculty to open the next quarter.')
        ->assertDontSee('Open Decisions');
});

it('uses the lowest quarter number if multiple quarters are open', function () {
    $student = studentDashboardQuarterCardUser(RoleName::STUDENT);
    $course = studentDashboardQuarterCardCourse();
    studentDashboardQuarterCardAssign($student, $course);
    $laterQuarter = studentDashboardQuarterCardQuarter($course, 4);
    $firstQuarter = studentDashboardQuarterCardQuarter($course, 2);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Quarter 2')
        ->assertDontSee('Quarter 4')
        ->assertSee(route('student.courses.quarters.decisions', [$course, $firstQuarter]))
        ->assertDontSee(route('student.courses.quarters.decisions', [$course, $laterQuarter]));
});

it('keeps current quarter scoping based on the authenticated student enrollment', function () {
    $student = studentDashboardQuarterCardUser(RoleName::STUDENT);
    $otherStudent = studentDashboardQuarterCardUser(RoleName::STUDENT);

    $ownCourse = studentDashboardQuarterCardCourse(['name' => 'Own Active Course']);
    studentDashboardQuarterCardAssign($student, $ownCourse);
    $ownQuarter = studentDashboardQuarterCardQuarter($ownCourse, 3);

    $otherCourse = studentDashboardQuarterCardCourse(['name' => 'Other Active Course']);
    studentDashboardQuarterCardAssign($otherStudent, $otherCourse);
    $otherQuarter = studentDashboardQuarterCardQuarter($otherCourse, 1);

    $this->actingAs($student)
        ->get('/student/dashboard?course_id='.$otherCourse->id.'&quarter_id='.$otherQuarter->id)
        ->assertOk()
        ->assertSee('Own Active Course')
        ->assertSee('Quarter 3')
        ->assertSee(route('student.courses.quarters.decisions', [$ownCourse, $ownQuarter]))
        ->assertDontSee('Other Active Course')
        ->assertDontSee(route('student.courses.quarters.decisions', [$otherCourse, $otherQuarter]));
});

it('does not show another student open quarter or course when the current student has no open quarter', function () {
    $student = studentDashboardQuarterCardUser(RoleName::STUDENT);
    $otherStudent = studentDashboardQuarterCardUser(RoleName::STUDENT);

    $ownCourse = studentDashboardQuarterCardCourse(['name' => 'Own Waiting Course']);
    studentDashboardQuarterCardAssign($student, $ownCourse);
    studentDashboardQuarterCardQuarter($ownCourse, 1, CourseQuarterState::LOCKED);

    $otherCourse = studentDashboardQuarterCardCourse(['name' => 'Other Open Course']);
    studentDashboardQuarterCardAssign($otherStudent, $otherCourse);
    studentDashboardQuarterCardQuarter($otherCourse, 5);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Own Waiting Course')
        ->assertSee('Waiting for faculty to open the next quarter.')
        ->assertDontSee('Other Open Course')
        ->assertDontSee('Quarter 5');
});

it('keeps faculty and admin users denied unless they also have valid student enrollment', function () {
    $faculty = studentDashboardQuarterCardUser(RoleName::FACULTY);
    $admin = studentDashboardQuarterCardUser(RoleName::ADMIN);
    $multiRoleStudent = studentDashboardQuarterCardUser(RoleName::ADMIN, RoleName::STUDENT);
    $course = studentDashboardQuarterCardCourse();
    studentDashboardQuarterCardAssign($multiRoleStudent, $course);
    studentDashboardQuarterCardQuarter($course, 1);

    Livewire::actingAs($faculty)
        ->test(Dashboard::class)
        ->assertForbidden();

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertForbidden();

    Livewire::actingAs($multiRoleStudent)
        ->test(Dashboard::class)
        ->assertSee('Current Quarter Decisions')
        ->assertSee('Quarter 1');
});

it('does not create decision or engine side effects when viewing the dashboard card', function () {
    $student = studentDashboardQuarterCardUser(RoleName::STUDENT);
    $course = studentDashboardQuarterCardCourse();
    studentDashboardQuarterCardAssign($student, $course);
    studentDashboardQuarterCardQuarter($course, 1);

    expect(FirmQuarterDecision::query()->count())->toBe(0);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Current Quarter Decisions');

    expect(FirmQuarterDecision::query()->count())->toBe(0)
        ->and(studentDashboardQuarterCardTableCount('engine_results'))->toBe(0)
        ->and(studentDashboardQuarterCardTableCount('statements'))->toBe(0)
        ->and(studentDashboardQuarterCardTableCount('certifications'))->toBe(0);
});

