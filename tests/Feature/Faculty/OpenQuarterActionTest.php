<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use App\Notifications\QuarterOpenedForStudents;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function openQuarterUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function openQuarterScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function openQuarterCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => openQuarterScenario()->id,
        'name' => 'Open Quarter Course',
        'state' => CourseState::DEPLOYED_TO_STUDENTS,
    ], $attributes));
}

function openQuarterAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function openQuarterCreateQuarter(Course $course, int $quarterNumber, CourseQuarterState $state = CourseQuarterState::LOCKED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
    ]);
}

function openQuarterStudent(array $attributes = []): User
{
    $student = User::factory()->create($attributes);
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function openQuarterAssignedEnrollment(Course $course, Firm $firm, ?User $student = null, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $student ??= openQuarterStudent();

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
function openQuarterTableCount(string $table): int
{
    return Schema::hasTable($table) ? DB::table($table)->count() : 0;
}

it('allows assigned faculty and co-faculty to access quarter management', function (string $facultyRole) {
    $faculty = openQuarterUser(RoleName::FACULTY);
    $course = openQuarterCourse();
    openQuarterCreateQuarter($course, 1);
    openQuarterAssignFaculty($course, $faculty, $facultyRole);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters', $course))
        ->assertOk()
        ->assertSee('Quarter Management')
        ->assertSee('Open Quarter Course')
        ->assertSee('Open Next Quarter');

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->assertOk();
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = openQuarterUser($role);
    $course = openQuarterCourse();
    openQuarterCreateQuarter($course, 1);

    $this->actingAs($user)
        ->get(route('faculty.courses.quarters', $course))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('opens Q1 and activates a deployed course with activity logs', function () {
    $faculty = openQuarterUser(RoleName::FACULTY);
    $course = openQuarterCourse();
    $quarter = openQuarterCreateQuarter($course, 1);
    openQuarterAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('openNextQuarter')
        ->assertHasNoErrors()
        ->assertDispatched('quarter-opened')
        ->assertSee('ACTIVE')
        ->assertSee('OPEN');

    $course->refresh();
    $quarter->refresh();

    expect($quarter->state)->toBe(CourseQuarterState::OPEN)
        ->and($quarter->opened_at)->not->toBeNull()
        ->and($quarter->opened_by_faculty_id)->toBe($faculty->id)
        ->and($course->state)->toBe(CourseState::ACTIVE)
        ->and(Activity::where('log_name', 'course_quarter')->where('subject_id', (string) $quarter->id)->count())->toBe(1)
        ->and(Activity::where('log_name', 'course_state')->where('subject_id', $course->id)->where('properties->reason', 'First quarter opened')->count())->toBe(1);
});

it('notifies assigned students after commit when opening a quarter and logs dispatch activity', function () {
    Notification::fake();

    $faculty = openQuarterUser(RoleName::FACULTY);
    $course = openQuarterCourse();
    $quarter = openQuarterCreateQuarter($course, 1);
    openQuarterAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Firm 1']);
    $firstEnrollment = openQuarterAssignedEnrollment($course, $firm, openQuarterStudent(['name' => 'First Student']));
    $secondEnrollment = openQuarterAssignedEnrollment($course, $firm, openQuarterStudent(['name' => 'Second Student']), EnrollmentState::ACTIVE);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('openNextQuarter')
        ->assertHasNoErrors();

    Notification::assertSentToTimes($firstEnrollment->user, QuarterOpenedForStudents::class, 1);
    Notification::assertSentToTimes($secondEnrollment->user, QuarterOpenedForStudents::class, 1);

    $batchIds = [];

    foreach ([$firstEnrollment, $secondEnrollment] as $enrollment) {
        Notification::assertSentTo(
            $enrollment->user,
            QuarterOpenedForStudents::class,
            function (QuarterOpenedForStudents $notification) use ($course, $quarter, &$batchIds): bool {
                $batchIds[] = $notification->batchId;

                return $notification->course->is($course)
                    && $notification->quarter->is($quarter)
                    && $notification->afterCommit === true
                    && $notification->toDatabase(new User)['batch_id'] === $notification->batchId;
            }
        );
    }

    $dispatchActivity = Activity::query()
        ->where('log_name', 'quarter_opened')
        ->where('subject_type', CourseQuarter::class)
        ->where('subject_id', (string) $quarter->id)
        ->firstOrFail();

    expect($batchIds)->toHaveCount(2)
        ->and($batchIds[0])->toBe($batchIds[1])
        ->and($dispatchActivity->causer_id)->toBe($faculty->id)
        ->and($dispatchActivity->properties->get('course_id'))->toBe($course->id)
        ->and($dispatchActivity->properties->get('quarter_id'))->toBe($quarter->id)
        ->and($dispatchActivity->properties->get('quarter_number'))->toBe(1)
        ->and($dispatchActivity->properties->get('batch_id'))->toBe($batchIds[0])
        ->and($dispatchActivity->properties->get('notified_student_count'))->toBe(2)
        ->and($dispatchActivity->properties->get('source'))->toBe('quarter_opened_notification');
});

it('filters quarter opened notification recipients to assigned students with firms in the course', function () {
    Notification::fake();

    $faculty = openQuarterUser(RoleName::FACULTY);
    $course = openQuarterCourse();
    openQuarterCreateQuarter($course, 1);
    openQuarterAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Firm 1']);
    $notifiedEnrollment = openQuarterAssignedEnrollment($course, $firm, openQuarterStudent(['name' => 'Assigned Student']));
    $noFirmStudent = openQuarterStudent(['name' => 'No Firm Student']);
    $enrolledOnlyStudent = openQuarterStudent(['name' => 'Enrolled Only Student']);
    $otherCourseStudent = openQuarterStudent(['name' => 'Other Course Student']);
    $facultyRoleUser = openQuarterUser(RoleName::FACULTY);
    $adminRoleUser = openQuarterUser(RoleName::ADMIN);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $noFirmStudent->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => null,
        'assigned_at' => now(),
    ]);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $enrolledOnlyStudent->id,
        'state' => EnrollmentState::ENROLLED,
        'assigned_to_firm_id' => null,
    ]);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $facultyRoleUser->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
    ]);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $adminRoleUser->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
    ]);

    $otherCourse = openQuarterCourse(['name' => 'Other Course']);
    $otherFirm = Firm::factory()->for($otherCourse)->create(['firm_number' => 1]);
    openQuarterAssignedEnrollment($otherCourse, $otherFirm, $otherCourseStudent);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('openNextQuarter')
        ->assertHasNoErrors();

    Notification::assertSentToTimes($notifiedEnrollment->user, QuarterOpenedForStudents::class, 1);
    Notification::assertNotSentTo($noFirmStudent, QuarterOpenedForStudents::class);
    Notification::assertNotSentTo($enrolledOnlyStudent, QuarterOpenedForStudents::class);
    Notification::assertNotSentTo($otherCourseStudent, QuarterOpenedForStudents::class);
    Notification::assertNotSentTo($facultyRoleUser, QuarterOpenedForStudents::class);
    Notification::assertNotSentTo($adminRoleUser, QuarterOpenedForStudents::class);

    $dispatchActivity = Activity::query()->where('log_name', 'quarter_opened')->firstOrFail();

    expect($dispatchActivity->properties->get('notified_student_count'))->toBe(1);
});

it('does not dispatch quarter opened notifications when opening fails', function () {
    Notification::fake();

    $faculty = openQuarterUser(RoleName::FACULTY);
    $course = openQuarterCourse(['state' => CourseState::FACULTY_GROUPS_FORMED]);
    openQuarterCreateQuarter($course, 1);
    openQuarterAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    openQuarterAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('openNextQuarter')
        ->assertHasErrors(['quarter']);

    Notification::assertNothingSent();

    expect(Activity::query()->where('log_name', 'quarter_opened')->count())->toBe(0);
});
it('opens later quarters while active without re-transitioning the course', function () {
    $faculty = openQuarterUser(RoleName::FACULTY);
    $course = openQuarterCourse(['state' => CourseState::ACTIVE]);
    $q1 = openQuarterCreateQuarter($course, 1, CourseQuarterState::OPEN);
    $q2 = openQuarterCreateQuarter($course, 2, CourseQuarterState::LOCKED);
    openQuarterAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('openNextQuarter')
        ->assertHasNoErrors();

    expect($course->refresh()->state)->toBe(CourseState::ACTIVE)
        ->and($q1->refresh()->state)->toBe(CourseQuarterState::OPEN)
        ->and($q2->refresh()->state)->toBe(CourseQuarterState::OPEN)
        ->and(Activity::where('log_name', 'course_state')->where('subject_id', $course->id)->count())->toBe(0)
        ->and(Activity::where('log_name', 'course_quarter')->where('subject_id', (string) $q2->id)->count())->toBe(1);
});

it('opens the lowest locked quarter only', function () {
    $faculty = openQuarterUser(RoleName::FACULTY);
    $course = openQuarterCourse(['state' => CourseState::ACTIVE]);
    $q1 = openQuarterCreateQuarter($course, 1, CourseQuarterState::CLOSED);
    $q2 = openQuarterCreateQuarter($course, 2, CourseQuarterState::LOCKED);
    $q3 = openQuarterCreateQuarter($course, 3, CourseQuarterState::LOCKED);
    openQuarterAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('openNextQuarter')
        ->assertHasNoErrors();

    expect($q1->refresh()->state)->toBe(CourseQuarterState::CLOSED)
        ->and($q2->refresh()->state)->toBe(CourseQuarterState::OPEN)
        ->and($q3->refresh()->state)->toBe(CourseQuarterState::LOCKED);
});

it('blocks opening quarters when the course is not ready', function () {
    $faculty = openQuarterUser(RoleName::FACULTY);
    $course = openQuarterCourse(['state' => CourseState::FACULTY_GROUPS_FORMED]);
    $quarter = openQuarterCreateQuarter($course, 1);
    openQuarterAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('openNextQuarter')
        ->assertHasErrors(['quarter'])
        ->assertSee('Course is not ready for quarter opening');

    expect($course->refresh()->state)->toBe(CourseState::FACULTY_GROUPS_FORMED)
        ->and($quarter->refresh()->state)->toBe(CourseQuarterState::LOCKED);
});

it('shows an empty state when no locked quarters remain', function () {
    $faculty = openQuarterUser(RoleName::FACULTY);
    $course = openQuarterCourse(['state' => CourseState::ACTIVE]);
    openQuarterCreateQuarter($course, 1, CourseQuarterState::OPEN);
    openQuarterAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->assertSee('No locked quarters remain')
        ->call('openNextQuarter')
        ->assertHasErrors(['quarter']);
});

it('does not expose close actions or create later workflow records', function () {
    $faculty = openQuarterUser(RoleName::FACULTY);
    $course = openQuarterCourse();
    openQuarterCreateQuarter($course, 1);
    openQuarterAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->assertDontSee('Close Quarter')
        ->call('openNextQuarter')
        ->assertHasNoErrors();

    expect(openQuarterTableCount('course_quarter_decisions_enabled'))->toBe(0)
        ->and(openQuarterTableCount('engine_results'))->toBe(0)
        ->and(openQuarterTableCount('statements'))->toBe(0)
        ->and(openQuarterTableCount('student_decisions'))->toBe(0);
});

it('links from faculty course detail once the course is deployed to students or later', function () {
    $faculty = openQuarterUser(RoleName::FACULTY);
    $readyCourse = openQuarterCourse(['state' => CourseState::DEPLOYED_TO_STUDENTS]);
    $earlyCourse = openQuarterCourse(['state' => CourseState::FACULTY_GROUPS_FORMED]);
    openQuarterAssignFaculty($readyCourse, $faculty);
    openQuarterAssignFaculty($earlyCourse, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $readyCourse))
        ->assertOk()
        ->assertSee('Manage quarters')
        ->assertSee(route('faculty.courses.quarters', $readyCourse), false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $earlyCourse))
        ->assertOk()
        ->assertDontSee('Manage quarters');
});
