<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Dashboard;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function studentDashboardUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentDashboardUserWithAttributes(array $attributes, RoleName ...$roles): User
{
    $user = User::factory()->create($attributes);

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentDashboardScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentDashboardCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => studentDashboardScenario()->id,
        'name' => 'Student Dashboard Course',
        'state' => CourseState::DEPLOYED_TO_STUDENTS,
    ], $attributes));
}

function studentDashboardAssignedEnrollment(User $student, ?Course $course = null, ?Firm $firm = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $course ??= studentDashboardCourse();
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Student Firm']);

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

it('registers the dashboard route and redirects holding to dashboard', function () {
    $student = studentDashboardUser(RoleName::STUDENT);

    expect(Route::has('student.dashboard'))->toBeTrue();

    $this->actingAs($student)
        ->get('/student/holding')
        ->assertRedirect(route('student.dashboard', absolute: false));
});

it('shows a safe empty state when no assigned or active enrollment exists', function (?EnrollmentState $state) {
    $student = studentDashboardUser(RoleName::STUDENT);

    if ($state !== null) {
        Enrollment::factory()->forCourse(studentDashboardCourse())->create([
            'user_id' => $student->id,
            'state' => $state,
            'assigned_to_firm_id' => null,
        ]);
    }

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Your course will become available when your faculty member deploys it.')
        ->assertDontSee('Current Quarter Decisions');
})->with([
    'no enrollment' => null,
    'invited only' => EnrollmentState::INVITED,
    'enrolled only' => EnrollmentState::ENROLLED,
]);

it('shows assigned enrollment course firm faculty and active team members', function (EnrollmentState $state) {
    $student = studentDashboardUserWithAttributes(['name' => 'Dashboard Student', 'email' => 'student@example.edu'], RoleName::STUDENT);
    $teammate = studentDashboardUserWithAttributes(['name' => 'Active Teammate', 'email' => 'teammate@example.edu'], RoleName::STUDENT);
    $removed = studentDashboardUserWithAttributes(['name' => 'Removed Teammate', 'email' => 'removed@example.edu'], RoleName::STUDENT);
    $faculty = studentDashboardUserWithAttributes(['name' => 'Primary Faculty'], RoleName::FACULTY);
    $course = studentDashboardCourse(['name' => 'Visible Student Course', 'primary_faculty_user_id' => $faculty->id]);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Visible Firm']);
    studentDashboardAssignedEnrollment($student, $course, $firm, $state);
    FirmTeamMember::factory()->for($firm)->for($teammate)->create(['active' => true, 'removed_at' => null]);
    FirmTeamMember::factory()->for($firm)->for($removed)->create(['active' => false, 'removed_at' => now()]);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Visible Student Course')
        ->assertSee($course->institution->name)
        ->assertSee('Primary Faculty')
        ->assertSee('Visible Firm')
        ->assertSee('Dashboard Student')
        ->assertSee('Active Teammate')
        ->assertDontSee('Removed Teammate')
        ->assertSee(CourseState::DEPLOYED_TO_STUDENTS->value)
        ->assertSee('Current Quarter Decisions')
        ->assertSee('Waiting for faculty to open the next quarter.');
})->with([
    EnrollmentState::ASSIGNED,
    EnrollmentState::ACTIVE,
]);

it('does not allow URL parameters to influence displayed course or firm', function () {
    $student = studentDashboardUser(RoleName::STUDENT);
    $ownCourse = studentDashboardCourse(['name' => 'Own Course']);
    $ownFirm = Firm::factory()->for($ownCourse)->create(['firm_number' => 1, 'name' => 'Own Firm']);
    studentDashboardAssignedEnrollment($student, $ownCourse, $ownFirm);

    $otherCourse = studentDashboardCourse(['name' => 'Other Course']);
    $otherFirm = Firm::factory()->for($otherCourse)->create(['firm_number' => 1, 'name' => 'Other Firm']);

    $this->actingAs($student)
        ->get('/student/dashboard?course_id='.$otherCourse->id.'&firm_id='.$otherFirm->id)
        ->assertOk()
        ->assertSee('Own Course')
        ->assertSee('Own Firm')
        ->assertDontSee('Other Course')
        ->assertDontSee('Other Firm');
});

it('scopes dashboard to the authenticated student own firm and allows same firm teammates', function () {
    $studentA = studentDashboardUserWithAttributes(['name' => 'Student A'], RoleName::STUDENT);
    $studentB = studentDashboardUserWithAttributes(['name' => 'Student B Same Firm'], RoleName::STUDENT);
    $studentC = studentDashboardUserWithAttributes(['name' => 'Student C Other Firm'], RoleName::STUDENT);
    $course = studentDashboardCourse(['name' => 'Shared Course']);
    $firmA = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Firm A']);
    $firmB = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Firm B']);

    studentDashboardAssignedEnrollment($studentA, $course, $firmA);
    studentDashboardAssignedEnrollment($studentB, $course, $firmA);
    studentDashboardAssignedEnrollment($studentC, $course, $firmB);

    $this->actingAs($studentA)
        ->get('/student/dashboard')
        ->assertOk()
        ->assertSee('Firm A')
        ->assertSee('Student B Same Firm')
        ->assertDontSee('Firm B')
        ->assertDontSee('Student C Other Firm');
});

it('does not create decision engine or certification records', function () {
    $student = studentDashboardUser(RoleName::STUDENT);
    studentDashboardAssignedEnrollment($student);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Current Quarter Decisions')
        ->assertSee('Waiting for faculty to open the next quarter.');

    expect(DB::table('engine_results')->count())->toBe(0)
        ->and(DB::getSchemaBuilder()->hasTable('certifications'))->toBeFalse();
});

