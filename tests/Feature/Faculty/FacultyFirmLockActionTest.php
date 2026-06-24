<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\Firms\FirmManager;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function facultyFirmLockUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyFirmLockStudent(array $attributes = []): User
{
    $student = User::factory()->create($attributes);
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function facultyFirmLockScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyFirmLockCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyFirmLockScenario()->id,
        'name' => 'Faculty Firm Lock Course',
        'state' => CourseState::FACULTY_STUDENTS_INVITED,
        'num_firms' => 2,
        'deployed_to_students_at' => null,
    ], $attributes));
}

function facultyFirmLockAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function facultyFirmLockAssignedEnrollment(Course $course, Firm $firm, ?User $student = null): Enrollment
{
    $student ??= facultyFirmLockStudent();

    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'registered_at' => now(),
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
    ]);

    FirmTeamMember::factory()->for($firm)->for($student)->create([
        'active' => true,
        'removed_at' => null,
    ]);

    return $enrollment;
}

it('allows assigned faculty and co-faculty to lock firms when all enrolled students are assigned', function (string $facultyRole) {
    Notification::fake();

    $faculty = facultyFirmLockUser(RoleName::FACULTY);
    $course = facultyFirmLockCourse();
    facultyFirmLockAssignFaculty($course, $faculty, $facultyRole);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $enrollment = facultyFirmLockAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('lockFirms')
        ->assertHasNoErrors()
        ->assertDispatched('firms-locked')
        ->assertSee('Firm assignments are locked and read-only.');

    $course->refresh();
    $enrollment->refresh();

    expect($course->state)->toBe(CourseState::FACULTY_GROUPS_FORMED)
        ->and($course->deployed_to_students_at)->toBeNull()
        ->and($enrollment->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($enrollment->assigned_to_firm_id)->toBe($firm->id);

    Notification::assertNothingSent();
})->with([
    'primary',
    'co',
]);

it('denies unassigned faculty students and admin-only users from locking firms', function (RoleName $role) {
    $user = facultyFirmLockUser($role);
    $course = facultyFirmLockCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    facultyFirmLockAssignedEnrollment($course, $firm);

    Livewire::actingAs($user)
        ->test(FirmManager::class, ['course' => $course])
        ->assertForbidden();

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED);
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('blocks lock when enrolled students remain unassigned and lists their names and emails', function () {
    $faculty = facultyFirmLockUser(RoleName::FACULTY);
    $course = facultyFirmLockCourse();
    facultyFirmLockAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    facultyFirmLockAssignedEnrollment($course, $firm);
    $student = facultyFirmLockStudent(['name' => 'Waiting Student', 'email' => 'waiting@example.edu']);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ENROLLED,
        'registered_at' => now(),
        'assigned_to_firm_id' => null,
        'assigned_at' => null,
    ]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('lockFirms')
        ->assertHasErrors(['lockFirms'])
        ->assertSee('Waiting Student')
        ->assertSee('waiting@example.edu');

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED);
});

it('logs the course transition activity when firms are locked', function () {
    $faculty = facultyFirmLockUser(RoleName::FACULTY);
    $course = facultyFirmLockCourse();
    facultyFirmLockAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    facultyFirmLockAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('lockFirms');

    $activity = Activity::query()
        ->where('log_name', 'course_state')
        ->where('subject_type', Course::class)
        ->where('subject_id', $course->id)
        ->firstOrFail();

    expect($activity->causer_id)->toBe($faculty->id)
        ->and($activity->properties->get('old_state'))->toBe(CourseState::FACULTY_STUDENTS_INVITED->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseState::FACULTY_GROUPS_FORMED->value)
        ->and($activity->properties->get('reason'))->toBe('Faculty locked firm assignments');
});

it('blocks create add remove and delete actions after firms are locked', function () {
    $faculty = facultyFirmLockUser(RoleName::FACULTY);
    $course = facultyFirmLockCourse(['state' => CourseState::FACULTY_GROUPS_FORMED]);
    facultyFirmLockAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Locked Firm']);
    $emptyFirm = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Locked Empty Firm']);
    $enrollment = facultyFirmLockAssignedEnrollment($course, $firm);
    $teamMember = FirmTeamMember::query()->where('firm_id', $firm->id)->firstOrFail();
    $unassigned = Enrollment::factory()->forCourse($course)->create([
        'user_id' => facultyFirmLockStudent()->id,
        'state' => EnrollmentState::ENROLLED,
        'registered_at' => now(),
        'assigned_to_firm_id' => null,
        'assigned_at' => null,
    ]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'New Locked Firm')
        ->call('createFirm')
        ->assertHasErrors(['firmName']);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('addMemberFirmId', $firm->id)
        ->set('addMemberEnrollmentId', $unassigned->id)
        ->call('addMember')
        ->assertHasErrors(['addMemberEnrollmentId']);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('removeMember', $teamMember->id)
        ->assertHasErrors(['addMemberEnrollmentId']);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deleteEmptyFirm', $emptyFirm->id)
        ->assertHasErrors(['addMemberFirmId']);

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_GROUPS_FORMED)
        ->and($enrollment->fresh()->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($teamMember->fresh()->active)->toBeTrue()
        ->and($emptyFirm->fresh())->not->toBeNull();
});

it('does not allow lock to run again once course is faculty groups formed or later', function (CourseState $state) {
    $faculty = facultyFirmLockUser(RoleName::FACULTY);
    $course = facultyFirmLockCourse(['state' => $state]);
    facultyFirmLockAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    facultyFirmLockAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('lockFirms')
        ->assertHasErrors(['lockFirms']);

    expect($course->fresh()->state)->toBe($state)
        ->and(Activity::query()->where('log_name', 'course_state')->count())->toBe(0);
})->with([
    CourseState::FACULTY_GROUPS_FORMED,
    CourseState::DEPLOYED_TO_STUDENTS,
    CourseState::ACTIVE,
    CourseState::COMPLETED,
]);

it('does not create deploy student dashboard engine decision or certification side effects', function () {
    Notification::fake();

    $faculty = facultyFirmLockUser(RoleName::FACULTY);
    $course = facultyFirmLockCourse();
    facultyFirmLockAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    facultyFirmLockAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('lockFirms')
        ->assertHasNoErrors();

    $course->refresh();

    expect($course->state)->toBe(CourseState::FACULTY_GROUPS_FORMED)
        ->and($course->deployed_to_students_at)->toBeNull()
        ->and(DB::table('engine_results')->count())->toBe(0)
        ->and(DB::getSchemaBuilder()->hasTable('certifications'))->toBeFalse();

    Notification::assertNothingSent();
});
