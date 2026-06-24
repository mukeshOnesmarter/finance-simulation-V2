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

function facultyFirmCreateUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyFirmCreateStudent(array $attributes = []): User
{
    $student = User::factory()->create($attributes);
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function facultyFirmCreateScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyFirmCreateCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyFirmCreateScenario()->id,
        'name' => 'Faculty Create Firm Course',
        'state' => CourseState::FACULTY_STUDENTS_INVITED,
        'num_firms' => 4,
    ], $attributes));
}

function facultyFirmCreateAssign(Course $course, User $faculty, string $role = 'primary'): void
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

function facultyFirmCreateEnrollment(Course $course, ?User $student = null, array $attributes = []): Enrollment
{
    $student ??= facultyFirmCreateStudent();

    return Enrollment::factory()->forCourse($course)->create(array_merge([
        'user_id' => $student?->id,
        'state' => EnrollmentState::ENROLLED,
        'registered_at' => now(),
        'assigned_to_firm_id' => null,
    ], $attributes));
}

it('allows assigned faculty and co-faculty to create firms', function (string $facultyRole) {
    $faculty = facultyFirmCreateUser(RoleName::FACULTY);
    $course = facultyFirmCreateCourse();
    facultyFirmCreateAssign($course, $faculty, $facultyRole);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'New Faculty Firm')
        ->call('createFirm')
        ->assertHasNoErrors()
        ->assertDispatched('firm-created');

    $this->assertDatabaseHas('firms', [
        'course_id' => $course->id,
        'name' => 'New Faculty Firm',
        'firm_number' => 1,
    ]);
})->with([
    'primary',
    'co',
]);

it('denies unassigned faculty students and admin-only users from creating firms', function (RoleName $role) {
    $user = facultyFirmCreateUser($role);
    $course = facultyFirmCreateCourse();

    Livewire::actingAs($user)
        ->test(FirmManager::class, ['course' => $course])
        ->assertForbidden();

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(0);
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('suggests the next firm name from the maximum firm number and allows faculty to override it', function () {
    $faculty = facultyFirmCreateUser(RoleName::FACULTY);
    $course = facultyFirmCreateCourse();
    facultyFirmCreateAssign($course, $faculty);
    Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Firm 1']);
    Firm::factory()->for($course)->create(['firm_number' => 3, 'name' => 'Firm 3']);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->assertSet('firmName', 'Firm 4')
        ->set('firmName', 'Custom Strategy Team')
        ->call('createFirm')
        ->assertHasNoErrors()
        ->assertSet('firmName', 'Firm 5');

    $this->assertDatabaseHas('firms', [
        'course_id' => $course->id,
        'name' => 'Custom Strategy Team',
        'firm_number' => 4,
    ]);
});

it('scopes firm name uniqueness to the course', function () {
    $faculty = facultyFirmCreateUser(RoleName::FACULTY);
    $course = facultyFirmCreateCourse();
    $otherCourse = facultyFirmCreateCourse();
    facultyFirmCreateAssign($course, $faculty);
    Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Scoped Firm']);
    Firm::factory()->for($otherCourse)->create(['firm_number' => 1, 'name' => 'Shared Firm Name']);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'Scoped Firm')
        ->call('createFirm')
        ->assertHasErrors(['firmName']);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'Shared Firm Name')
        ->call('createFirm')
        ->assertHasNoErrors();

    expect(Firm::query()->where('name', 'Shared Firm Name')->count())->toBe(2);
});

it('creates initial members and transitions selected enrollments to assigned', function () {
    $faculty = facultyFirmCreateUser(RoleName::FACULTY);
    $course = facultyFirmCreateCourse();
    facultyFirmCreateAssign($course, $faculty);
    $firstEnrollment = facultyFirmCreateEnrollment($course, facultyFirmCreateStudent(['name' => 'First Student']));
    $secondEnrollment = facultyFirmCreateEnrollment($course, facultyFirmCreateStudent(['name' => 'Second Student']));

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'Initial Member Firm')
        ->set('initialMemberEnrollmentIds', [$firstEnrollment->id, $secondEnrollment->id])
        ->call('createFirm')
        ->assertHasNoErrors();

    $firm = Firm::query()->where('course_id', $course->id)->where('name', 'Initial Member Firm')->sole();

    expect($firm->teamMembers()->count())->toBe(2)
        ->and($firstEnrollment->fresh()->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($firstEnrollment->fresh()->assigned_to_firm_id)->toBe($firm->id)
        ->and($secondEnrollment->fresh()->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($secondEnrollment->fresh()->assigned_to_firm_id)->toBe($firm->id);

    foreach ([$firstEnrollment, $secondEnrollment] as $enrollment) {
        $this->assertDatabaseHas('firm_team_members', [
            'firm_id' => $firm->id,
            'user_id' => $enrollment->user_id,
            'assigned_by_faculty_id' => $faculty->id,
            'active' => true,
        ]);
    }
});

it('rejects invalid selected enrollments without partial firm or member state', function (Closure $makeInvalidEnrollment) {
    $faculty = facultyFirmCreateUser(RoleName::FACULTY);
    $course = facultyFirmCreateCourse();
    facultyFirmCreateAssign($course, $faculty);
    $invalidEnrollment = $makeInvalidEnrollment($course);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'Invalid Member Firm')
        ->set('initialMemberEnrollmentIds', [$invalidEnrollment->id])
        ->call('createFirm')
        ->assertHasErrors(['initialMemberEnrollmentIds']);

    expect(Firm::query()->where('course_id', $course->id)->where('name', 'Invalid Member Firm')->count())->toBe(0)
        ->and(FirmTeamMember::query()->count())->toBe(0)
        ->and($invalidEnrollment->fresh()->assigned_to_firm_id)->toBe($invalidEnrollment->assigned_to_firm_id)
        ->and($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED);
})->with([
    'other course enrollment' => [fn (Course $course) => facultyFirmCreateEnrollment(facultyFirmCreateCourse())],
    'already assigned enrollment' => [function (Course $course) {
        $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);

        return facultyFirmCreateEnrollment($course, facultyFirmCreateStudent(), [
            'assigned_to_firm_id' => $firm->id,
        ]);
    }],
    'enrollment without user' => [fn (Course $course) => facultyFirmCreateEnrollment($course, null, ['user_id' => null])],
    'non student user enrollment' => [function (Course $course) {
        $facultyUser = facultyFirmCreateUser(RoleName::FACULTY);

        return facultyFirmCreateEnrollment($course, $facultyUser);
    }],
]);

it('logs firm creation and member add activity', function () {
    $faculty = facultyFirmCreateUser(RoleName::FACULTY);
    $course = facultyFirmCreateCourse();
    facultyFirmCreateAssign($course, $faculty);
    $enrollment = facultyFirmCreateEnrollment($course);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'Logged Firm')
        ->set('initialMemberEnrollmentIds', [$enrollment->id])
        ->call('createFirm')
        ->assertHasNoErrors();

    $firm = Firm::query()->where('name', 'Logged Firm')->sole();
    $teamMember = FirmTeamMember::query()->where('firm_id', $firm->id)->sole();
    $firmActivity = Activity::query()->where('log_name', 'firm')->where('subject_id', $firm->id)->firstOrFail();
    $memberActivity = Activity::query()->where('log_name', 'firm_member')->where('subject_id', (string) $teamMember->id)->firstOrFail();

    expect($firmActivity->description)->toBe('firm created')
        ->and($firmActivity->causer_id)->toBe($faculty->id)
        ->and($firmActivity->properties->get('course_id'))->toBe($course->id)
        ->and($firmActivity->properties->get('firm_id'))->toBe($firm->id)
        ->and($firmActivity->properties->get('firm_name'))->toBe('Logged Firm')
        ->and($firmActivity->properties->get('source'))->toBe('faculty_create')
        ->and($memberActivity->description)->toBe('firm member added')
        ->and($memberActivity->causer_id)->toBe($faculty->id)
        ->and($memberActivity->properties->get('course_id'))->toBe($course->id)
        ->and($memberActivity->properties->get('firm_id'))->toBe($firm->id)
        ->and($memberActivity->properties->get('enrollment_id'))->toBe($enrollment->id)
        ->and($memberActivity->properties->get('user_id'))->toBe($enrollment->user_id)
        ->and($memberActivity->properties->get('source'))->toBe('initial_assignment');
});

it('blocks firm creation outside the faculty students invited state', function (CourseState $state) {
    $faculty = facultyFirmCreateUser(RoleName::FACULTY);
    $course = facultyFirmCreateCourse(['state' => $state]);
    facultyFirmCreateAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'Blocked State Firm')
        ->call('createFirm')
        ->assertHasErrors(['firmName']);

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and($course->fresh()->state)->toBe($state);
})->with([
    CourseState::DEPLOYED_TO_FACULTY,
    CourseState::FACULTY_GROUPS_FORMED,
    CourseState::DEPLOYED_TO_STUDENTS,
    CourseState::ACTIVE,
    CourseState::COMPLETED,
]);

it('does not transition course state or create later workflow side effects', function () {
    Notification::fake();

    $faculty = facultyFirmCreateUser(RoleName::FACULTY);
    $course = facultyFirmCreateCourse();
    facultyFirmCreateAssign($course, $faculty);
    $enrollment = facultyFirmCreateEnrollment($course);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'Side Effect Boundary Firm')
        ->set('initialMemberEnrollmentIds', [$enrollment->id])
        ->call('createFirm')
        ->assertHasNoErrors();

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED)
        ->and(DB::table('engine_results')->count())->toBe(0)
        ->and(DB::getSchemaBuilder()->hasTable('certifications'))->toBeFalse();

    Notification::assertNothingSent();
});

