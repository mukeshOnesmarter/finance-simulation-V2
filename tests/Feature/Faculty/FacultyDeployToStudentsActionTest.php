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
use App\Notifications\CourseDeployedToStudents;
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

function facultyDeployStudentsUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyDeployStudentsStudent(array $attributes = []): User
{
    $student = User::factory()->create($attributes);
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function facultyDeployStudentsScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyDeployStudentsCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyDeployStudentsScenario()->id,
        'name' => 'Deploy Students Course',
        'state' => CourseState::FACULTY_GROUPS_FORMED,
        'deployed_to_students_at' => null,
    ], $attributes));
}

function facultyDeployStudentsAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function facultyDeployStudentsAssignedEnrollment(Course $course, Firm $firm, ?User $student = null): Enrollment
{
    $student ??= facultyDeployStudentsStudent();

    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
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

it('allows assigned faculty and co-faculty to deploy to students', function (string $facultyRole) {
    Notification::fake();

    $faculty = facultyDeployStudentsUser(RoleName::FACULTY);
    $course = facultyDeployStudentsCourse();
    facultyDeployStudentsAssignFaculty($course, $faculty, $facultyRole);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Firm 1']);
    $enrollment = facultyDeployStudentsAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deployToStudents')
        ->assertHasNoErrors()
        ->assertDispatched('course-deployed-to-students')
        ->assertSee('Course has been deployed to students.');

    $course->refresh();
    $enrollment->refresh();

    expect($course->state)->toBe(CourseState::DEPLOYED_TO_STUDENTS)
        ->and($course->deployed_to_students_at)->not->toBeNull()
        ->and($enrollment->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($enrollment->assigned_to_firm_id)->toBe($firm->id);

    Notification::assertSentTo($enrollment->user, CourseDeployedToStudents::class);
})->with([
    'primary',
    'co',
]);

it('denies unassigned faculty students and admin-only users from deploying', function (RoleName $role) {
    Notification::fake();

    $user = facultyDeployStudentsUser($role);
    $course = facultyDeployStudentsCourse();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    facultyDeployStudentsAssignedEnrollment($course, $firm);

    Livewire::actingAs($user)
        ->test(FirmManager::class, ['course' => $course])
        ->assertForbidden();

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_GROUPS_FORMED);
    Notification::assertNothingSent();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('blocks deploy before faculty groups are formed', function (CourseState $state) {
    Notification::fake();

    $faculty = facultyDeployStudentsUser(RoleName::FACULTY);
    $course = facultyDeployStudentsCourse(['state' => $state]);
    facultyDeployStudentsAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    facultyDeployStudentsAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deployToStudents')
        ->assertHasErrors(['deployToStudents']);

    expect($course->fresh()->state)->toBe($state)
        ->and($course->fresh()->deployed_to_students_at)->toBeNull();
    Notification::assertNothingSent();
})->with([
    CourseState::DEPLOYED_TO_FACULTY,
    CourseState::FACULTY_STUDENTS_INVITED,
]);

it('blocks deploy when no assigned students exist', function () {
    Notification::fake();

    $faculty = facultyDeployStudentsUser(RoleName::FACULTY);
    $course = facultyDeployStudentsCourse();
    facultyDeployStudentsAssignFaculty($course, $faculty);
    Firm::factory()->for($course)->create(['firm_number' => 1]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deployToStudents')
        ->assertHasErrors(['deployToStudents'])
        ->assertSee('Assign at least one student to a firm before deploying to students.');

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_GROUPS_FORMED)
        ->and($course->fresh()->deployed_to_students_at)->toBeNull();
    Notification::assertNothingSent();
});

it('sends one after-commit notification per assigned student with a shared batch id', function () {
    Notification::fake();

    $faculty = facultyDeployStudentsUser(RoleName::FACULTY);
    $course = facultyDeployStudentsCourse();
    facultyDeployStudentsAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Firm 1']);
    $firstEnrollment = facultyDeployStudentsAssignedEnrollment($course, $firm, facultyDeployStudentsStudent(['name' => 'First Student']));
    $secondEnrollment = facultyDeployStudentsAssignedEnrollment($course, $firm, facultyDeployStudentsStudent(['name' => 'Second Student']));
    Enrollment::factory()->forCourse($course)->create([
        'user_id' => facultyDeployStudentsStudent(['name' => 'Unassigned Student'])->id,
        'state' => EnrollmentState::ENROLLED,
        'assigned_to_firm_id' => null,
    ]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deployToStudents');

    Notification::assertSentToTimes($firstEnrollment->user, CourseDeployedToStudents::class, 1);
    Notification::assertSentToTimes($secondEnrollment->user, CourseDeployedToStudents::class, 1);

    $batchIds = [];

    foreach ([$firstEnrollment, $secondEnrollment] as $enrollment) {
        Notification::assertSentTo(
            $enrollment->user,
            CourseDeployedToStudents::class,
            function (CourseDeployedToStudents $notification) use ($course, $firm, &$batchIds): bool {
                $batchIds[] = $notification->batchId;

                return $notification->course->is($course)
                    && $notification->firm->is($firm)
                    && $notification->afterCommit === true
                    && $notification->toDatabase(new User)['batch_id'] === $notification->batchId;
            }
        );
    }

    expect($batchIds)->toHaveCount(2)
        ->and($batchIds[0])->toBe($batchIds[1]);
});

it('logs dispatch activity and course transition activity', function () {
    Notification::fake();

    $faculty = facultyDeployStudentsUser(RoleName::FACULTY);
    $course = facultyDeployStudentsCourse();
    facultyDeployStudentsAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    facultyDeployStudentsAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deployToStudents');

    $dispatchActivity = Activity::query()
        ->where('log_name', 'student_deployment')
        ->where('subject_type', Course::class)
        ->where('subject_id', $course->id)
        ->firstOrFail();

    $transitionActivity = Activity::query()
        ->where('log_name', 'course_state')
        ->where('subject_type', Course::class)
        ->where('subject_id', $course->id)
        ->firstOrFail();

    expect($dispatchActivity->causer_id)->toBe($faculty->id)
        ->and($dispatchActivity->properties->get('course_id'))->toBe($course->id)
        ->and($dispatchActivity->properties->get('batch_id'))->not->toBeEmpty()
        ->and($dispatchActivity->properties->get('notified_student_count'))->toBe(1)
        ->and($dispatchActivity->properties->get('source'))->toBe('deploy_to_students')
        ->and($transitionActivity->properties->get('old_state'))->toBe(CourseState::FACULTY_GROUPS_FORMED->value)
        ->and($transitionActivity->properties->get('new_state'))->toBe(CourseState::DEPLOYED_TO_STUDENTS->value)
        ->and($transitionActivity->properties->get('reason'))->toBe('Faculty deployed course to students');
});

it('does not send duplicate notifications on a second deploy attempt', function () {
    Notification::fake();

    $faculty = facultyDeployStudentsUser(RoleName::FACULTY);
    $course = facultyDeployStudentsCourse();
    facultyDeployStudentsAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $enrollment = facultyDeployStudentsAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deployToStudents')
        ->call('deployToStudents')
        ->assertDispatched('course-already-deployed-to-students');

    Notification::assertSentToTimes($enrollment->user, CourseDeployedToStudents::class, 1);

    expect(Activity::query()->where('log_name', 'student_deployment')->count())->toBe(1)
        ->and($course->fresh()->state)->toBe(CourseState::DEPLOYED_TO_STUDENTS);
});

it('renders deployed and disabled UI after deployment', function () {
    Notification::fake();

    $faculty = facultyDeployStudentsUser(RoleName::FACULTY);
    $course = facultyDeployStudentsCourse();
    facultyDeployStudentsAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    facultyDeployStudentsAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->assertSee('Students will be notified that the course is now accessible. This action cannot be undone.')
        ->assertSee('Deploy to students')
        ->call('deployToStudents')
        ->assertSee('Course has been deployed to students.')
        ->assertDontSee('Students will be notified that the course is now accessible. This action cannot be undone.');
});

it('does not create active engine decision or certification records', function () {
    Notification::fake();

    $faculty = facultyDeployStudentsUser(RoleName::FACULTY);
    $course = facultyDeployStudentsCourse();
    facultyDeployStudentsAssignFaculty($course, $faculty);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $enrollment = facultyDeployStudentsAssignedEnrollment($course, $firm);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deployToStudents');

    expect($course->fresh()->state)->toBe(CourseState::DEPLOYED_TO_STUDENTS)
        ->and($course->fresh()->state)->not->toBe(CourseState::ACTIVE)
        ->and($enrollment->fresh()->state)->toBe(EnrollmentState::ASSIGNED)
        ->and(DB::table('engine_results')->count())->toBe(0)
        ->and(DB::getSchemaBuilder()->hasTable('certifications'))->toBeFalse();
});
