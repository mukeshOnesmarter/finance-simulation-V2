<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Decisions\DecisionWorkspace;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function decisionWorkspaceAuthUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function decisionWorkspaceAuthScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function decisionWorkspaceAuthCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => decisionWorkspaceAuthScenario()->id,
        'name' => 'Student Decisions Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function decisionWorkspaceAuthQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::OPEN, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
    ]);
}

function decisionWorkspaceAuthEnrollment(User $student, Course $course, ?Firm $firm = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Authorized Firm']);

    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => $state,
        'assigned_to_firm_id' => $firm?->id,
        'assigned_at' => $firm ? now() : null,
        'registered_at' => now(),
    ]);
}

it('allows an assigned student to access the decision workspace', function () {
    $student = decisionWorkspaceAuthUser(RoleName::STUDENT);
    $course = decisionWorkspaceAuthCourse(['name' => 'Authorized Decisions']);
    $quarter = decisionWorkspaceAuthQuarter($course);
    decisionWorkspaceAuthEnrollment($student, $course);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertOk()
        ->assertSee('Authorized Decisions')
        ->assertSee('Quarter 1')
        ->assertSee('Authorized Firm');

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk();
});

it('redirects unauthenticated users to login', function () {
    $course = decisionWorkspaceAuthCourse();
    $quarter = decisionWorkspaceAuthQuarter($course);

    $this->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertRedirect(route('login'));
});

it('denies students who are not enrolled in the course', function () {
    $student = decisionWorkspaceAuthUser(RoleName::STUDENT);
    $course = decisionWorkspaceAuthCourse();
    $quarter = decisionWorkspaceAuthQuarter($course);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertForbidden();
});

it('denies students whose enrollment is not assigned or active', function (EnrollmentState $state) {
    $student = decisionWorkspaceAuthUser(RoleName::STUDENT);
    $course = decisionWorkspaceAuthCourse();
    $quarter = decisionWorkspaceAuthQuarter($course);
    decisionWorkspaceAuthEnrollment($student, $course, state: $state);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertForbidden();
})->with([
    EnrollmentState::INVITED,
    EnrollmentState::ENROLLED,
]);

it('denies students without an assigned firm', function () {
    $student = decisionWorkspaceAuthUser(RoleName::STUDENT);
    $course = decisionWorkspaceAuthCourse();
    $quarter = decisionWorkspaceAuthQuarter($course);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => null,
        'assigned_at' => null,
    ]);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertForbidden();
});

it('denies a student from another course', function () {
    $student = decisionWorkspaceAuthUser(RoleName::STUDENT);
    $course = decisionWorkspaceAuthCourse(['name' => 'Target Course']);
    $quarter = decisionWorkspaceAuthQuarter($course);
    $otherCourse = decisionWorkspaceAuthCourse(['name' => 'Other Course']);
    decisionWorkspaceAuthEnrollment($student, $otherCourse);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertForbidden();
});

it('denies access when the course is not active', function () {
    $student = decisionWorkspaceAuthUser(RoleName::STUDENT);
    $course = decisionWorkspaceAuthCourse(['state' => CourseState::DEPLOYED_TO_STUDENTS]);
    $quarter = decisionWorkspaceAuthQuarter($course);
    decisionWorkspaceAuthEnrollment($student, $course);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertForbidden();
});

it('denies access when the quarter is not open', function (CourseQuarterState $state) {
    $student = decisionWorkspaceAuthUser(RoleName::STUDENT);
    $course = decisionWorkspaceAuthCourse();
    $quarter = decisionWorkspaceAuthQuarter($course, $state);
    decisionWorkspaceAuthEnrollment($student, $course);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertForbidden();
})->with([
    CourseQuarterState::LOCKED,
    CourseQuarterState::CLOSED,
]);

it('denies access when the quarter belongs to another course', function () {
    $student = decisionWorkspaceAuthUser(RoleName::STUDENT);
    $course = decisionWorkspaceAuthCourse();
    $otherCourse = decisionWorkspaceAuthCourse();
    $otherQuarter = decisionWorkspaceAuthQuarter($otherCourse);
    decisionWorkspaceAuthEnrollment($student, $course);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $otherQuarter]))
        ->assertForbidden();
});

it('denies faculty-only and admin-only users', function (RoleName $role) {
    $user = decisionWorkspaceAuthUser($role);
    $course = decisionWorkspaceAuthCourse();
    $quarter = decisionWorkspaceAuthQuarter($course);

    $this->actingAs($user)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::ADMIN,
]);

it('allows a multi-role admin student with a valid assigned enrollment', function () {
    $student = decisionWorkspaceAuthUser(RoleName::ADMIN, RoleName::STUDENT);
    $course = decisionWorkspaceAuthCourse(['name' => 'Multi Role Course']);
    $quarter = decisionWorkspaceAuthQuarter($course);
    decisionWorkspaceAuthEnrollment($student, $course);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertOk()
        ->assertSee('Multi Role Course');
});
