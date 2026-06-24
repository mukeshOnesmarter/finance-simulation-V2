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

function facultyFirmMembersUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyFirmMembersStudent(array $attributes = []): User
{
    $student = User::factory()->create($attributes);
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function facultyFirmMembersScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyFirmMembersCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyFirmMembersScenario()->id,
        'name' => 'Faculty Member Management Course',
        'state' => CourseState::FACULTY_STUDENTS_INVITED,
        'num_firms' => 4,
    ], $attributes));
}

function facultyFirmMembersAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function facultyFirmMembersEnrollment(Course $course, ?User $student = null, array $attributes = []): Enrollment
{
    $student ??= facultyFirmMembersStudent();

    return Enrollment::factory()->forCourse($course)->create(array_merge([
        'user_id' => $student?->id,
        'state' => EnrollmentState::ENROLLED,
        'registered_at' => now(),
        'assigned_to_firm_id' => null,
        'assigned_at' => null,
    ], $attributes));
}

it('allows assigned faculty and co-faculty to add members to firms', function (string $facultyRole) {
    $faculty = facultyFirmMembersUser(RoleName::FACULTY);
    $course = facultyFirmMembersCourse();
    facultyFirmMembersAssignFaculty($course, $faculty, $facultyRole);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Alpha']);
    $enrollment = facultyFirmMembersEnrollment($course);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('addMemberFirmId', $firm->id)
        ->set('addMemberEnrollmentId', $enrollment->id)
        ->call('addMember')
        ->assertHasNoErrors()
        ->assertDispatched('firm-member-added');

    $this->assertDatabaseHas('firm_team_members', [
        'firm_id' => $firm->id,
        'user_id' => $enrollment->user_id,
        'assigned_by_faculty_id' => $faculty->id,
        'active' => true,
    ]);

    expect($enrollment->fresh()->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($enrollment->fresh()->assigned_to_firm_id)->toBe($firm->id)
        ->and($enrollment->fresh()->assigned_at)->not->toBeNull();
})->with([
    'primary',
    'co',
]);

it('denies unassigned faculty and non faculty users from adding members', function (RoleName $role) {
    $user = facultyFirmMembersUser($role);
    $course = facultyFirmMembersCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $enrollment = facultyFirmMembersEnrollment($course);

    Livewire::actingAs($user)
        ->test(FirmManager::class, ['course' => $course])
        ->assertForbidden();

    expect(FirmTeamMember::query()->count())->toBe(0)
        ->and($enrollment->fresh()->state)->toBe(EnrollmentState::ENROLLED)
        ->and($firm->exists)->toBeTrue();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('rejects invalid firm or enrollment selections without partial add state', function (Closure $makeInvalidSelection, string $expectedErrorKey) {
    $faculty = facultyFirmMembersUser(RoleName::FACULTY);
    $course = facultyFirmMembersCourse();
    facultyFirmMembersAssignFaculty($course, $faculty);
    $validFirm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $validEnrollment = facultyFirmMembersEnrollment($course);
    [$firmId, $enrollmentId] = $makeInvalidSelection($course, $validFirm, $validEnrollment);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('addMemberFirmId', $firmId)
        ->set('addMemberEnrollmentId', $enrollmentId)
        ->call('addMember')
        ->assertHasErrors([$expectedErrorKey]);

    expect(FirmTeamMember::query()->count())->toBe(0)
        ->and($validEnrollment->fresh()->state)->toBe(EnrollmentState::ENROLLED);
})->with([
    'wrong course firm' => [function (Course $course, Firm $validFirm, Enrollment $validEnrollment) {
        $otherCourse = facultyFirmMembersCourse();
        $otherFirm = Firm::factory()->for($otherCourse)->create(['firm_number' => 1]);

        return [$otherFirm->id, $validEnrollment->id];
    }, 'addMemberFirmId'],
    'wrong course enrollment' => [function (Course $course, Firm $validFirm, Enrollment $validEnrollment) {
        $otherEnrollment = facultyFirmMembersEnrollment(facultyFirmMembersCourse());

        return [$validFirm->id, $otherEnrollment->id];
    }, 'addMemberEnrollmentId'],
    'already assigned enrollment' => [function (Course $course, Firm $validFirm, Enrollment $validEnrollment) {
        $otherFirm = Firm::factory()->for($course)->create(['firm_number' => 2]);
        $assignedEnrollment = facultyFirmMembersEnrollment($course, facultyFirmMembersStudent(), [
            'state' => EnrollmentState::ASSIGNED,
            'assigned_to_firm_id' => $otherFirm->id,
            'assigned_at' => now(),
        ]);

        return [$validFirm->id, $assignedEnrollment->id];
    }, 'addMemberEnrollmentId'],
    'enrollment without user' => [function (Course $course, Firm $validFirm, Enrollment $validEnrollment) {
        $nullUserEnrollment = facultyFirmMembersEnrollment($course, null, ['user_id' => null]);

        return [$validFirm->id, $nullUserEnrollment->id];
    }, 'addMemberEnrollmentId'],
    'non student user' => [function (Course $course, Firm $validFirm, Enrollment $validEnrollment) {
        $facultyUser = facultyFirmMembersUser(RoleName::FACULTY);
        $nonStudentEnrollment = facultyFirmMembersEnrollment($course, $facultyUser);

        return [$validFirm->id, $nonStudentEnrollment->id];
    }, 'addMemberEnrollmentId'],
]);

it('removes members by marking membership removed and enrollment unassigned without hard deleting', function () {
    $faculty = facultyFirmMembersUser(RoleName::FACULTY);
    $course = facultyFirmMembersCourse();
    facultyFirmMembersAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $student = facultyFirmMembersStudent(['name' => 'Remove Me']);
    $enrollment = facultyFirmMembersEnrollment($course, $student, [
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
    ]);
    $teamMember = FirmTeamMember::factory()->for($firm)->for($student)->create([
        'active' => true,
        'removed_at' => null,
    ]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('removeMember', $teamMember->id)
        ->assertHasNoErrors()
        ->assertDispatched('firm-member-removed');

    $teamMember->refresh();
    $enrollment->refresh();

    expect($teamMember->exists)->toBeTrue()
        ->and($teamMember->active)->toBeFalse()
        ->and($teamMember->removed_at)->not->toBeNull()
        ->and($teamMember->removed_by_faculty_id)->toBe($faculty->id)
        ->and($teamMember->removal_reason)->toBe('Faculty removed student from firm')
        ->and($enrollment->state)->toBe(EnrollmentState::ENROLLED)
        ->and($enrollment->assigned_to_firm_id)->toBeNull()
        ->and($enrollment->assigned_at)->toBeNull();
});

it('logs firm member removal activity', function () {
    $faculty = facultyFirmMembersUser(RoleName::FACULTY);
    $course = facultyFirmMembersCourse();
    facultyFirmMembersAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $student = facultyFirmMembersStudent();
    $enrollment = facultyFirmMembersEnrollment($course, $student, [
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
    ]);
    $teamMember = FirmTeamMember::factory()->for($firm)->for($student)->create(['active' => true]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('removeMember', $teamMember->id);

    $activity = Activity::query()
        ->where('log_name', 'firm_member')
        ->where('description', 'firm member removed')
        ->firstOrFail();

    expect($activity->subject_id)->toBe((string) $teamMember->id)
        ->and($activity->causer_id)->toBe($faculty->id)
        ->and($activity->properties->get('course_id'))->toBe($course->id)
        ->and($activity->properties->get('firm_id'))->toBe($firm->id)
        ->and($activity->properties->get('enrollment_id'))->toBe($enrollment->id)
        ->and($activity->properties->get('user_id'))->toBe($student->id)
        ->and($activity->properties->get('source'))->toBe('manual_remove');
});

it('deletes empty firms and blocks deleting non-empty firms', function () {
    $faculty = facultyFirmMembersUser(RoleName::FACULTY);
    $course = facultyFirmMembersCourse();
    facultyFirmMembersAssignFaculty($course, $faculty);
    $emptyFirm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Empty Firm']);
    $nonEmptyFirm = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Non Empty Firm']);
    FirmTeamMember::factory()->for($nonEmptyFirm)->for(facultyFirmMembersStudent())->create(['active' => true]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deleteEmptyFirm', $nonEmptyFirm->id)
        ->assertHasErrors(['addMemberFirmId']);

    expect($nonEmptyFirm->fresh())->not->toBeNull();

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deleteEmptyFirm', $emptyFirm->id)
        ->assertHasNoErrors()
        ->assertDispatched('empty-firm-deleted');

    expect($emptyFirm->fresh())->toBeNull();

    $activity = Activity::query()
        ->where('log_name', 'firm')
        ->where('description', 'deleted_empty_firm')
        ->firstOrFail();

    expect($activity->properties->get('course_id'))->toBe($course->id)
        ->and($activity->properties->get('firm_id'))->toBe($emptyFirm->id)
        ->and($activity->properties->get('firm_name'))->toBe('Empty Firm')
        ->and($activity->properties->get('source'))->toBe('faculty_delete_empty');
});

it('blocks add remove and delete actions once firms are locked or later', function (CourseState $state) {
    $faculty = facultyFirmMembersUser(RoleName::FACULTY);
    $course = facultyFirmMembersCourse(['state' => $state]);
    facultyFirmMembersAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $student = facultyFirmMembersStudent();
    $enrolled = facultyFirmMembersEnrollment($course);
    $assigned = facultyFirmMembersEnrollment($course, $student, [
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
    ]);
    $teamMember = FirmTeamMember::factory()->for($firm)->for($student)->create(['active' => true]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('addMemberFirmId', $firm->id)
        ->set('addMemberEnrollmentId', $enrolled->id)
        ->call('addMember')
        ->assertHasErrors(['addMemberEnrollmentId']);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('removeMember', $teamMember->id)
        ->assertHasErrors(['addMemberEnrollmentId']);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deleteEmptyFirm', $firm->id)
        ->assertHasErrors(['addMemberFirmId']);

    expect($course->fresh()->state)->toBe($state)
        ->and($enrolled->fresh()->state)->toBe(EnrollmentState::ENROLLED)
        ->and($assigned->fresh()->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($teamMember->fresh()->active)->toBeTrue()
        ->and($firm->fresh())->not->toBeNull();
})->with([
    CourseState::FACULTY_GROUPS_FORMED,
    CourseState::DEPLOYED_TO_STUDENTS,
    CourseState::ACTIVE,
    CourseState::COMPLETED,
]);

it('does not create lock deploy student dashboard engine or certification side effects', function () {
    Notification::fake();

    $faculty = facultyFirmMembersUser(RoleName::FACULTY);
    $course = facultyFirmMembersCourse();
    facultyFirmMembersAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $enrollment = facultyFirmMembersEnrollment($course);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('addMemberFirmId', $firm->id)
        ->set('addMemberEnrollmentId', $enrollment->id)
        ->call('addMember')
        ->assertHasNoErrors();

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED)
        ->and(DB::table('engine_results')->count())->toBe(0)
        ->and(DB::getSchemaBuilder()->hasTable('certifications'))->toBeFalse();

    Notification::assertNothingSent();
});
