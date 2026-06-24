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

function batch3DeployUser(array $attributes = [], RoleName ...$roles): User
{
    $user = User::factory()->create($attributes);

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function batch3DeployScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function batch3DeployCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => batch3DeployScenario()->id,
        'name' => 'Batch 3 Deploy Course',
        'state' => CourseState::FACULTY_GROUPS_FORMED,
        'deployed_to_students_at' => null,
    ], $attributes));
}

function batch3DeployAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function batch3DeployAssignedEnrollment(Course $course, Firm $firm, User $student): Enrollment
{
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

it('proves deploy to students sends one notification per assigned student and is idempotent', function () {
    Notification::fake();

    $faculty = batch3DeployUser(['name' => 'Deploy Faculty'], RoleName::FACULTY);
    $course = batch3DeployCourse();
    batch3DeployAssignFaculty($course, $faculty);
    $firmOne = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Alpha Firm']);
    $firmTwo = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Beta Firm']);
    $firstEnrollment = batch3DeployAssignedEnrollment($course, $firmOne, batch3DeployUser(['name' => 'First Student'], RoleName::STUDENT));
    $secondEnrollment = batch3DeployAssignedEnrollment($course, $firmTwo, batch3DeployUser(['name' => 'Second Student'], RoleName::STUDENT));

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deployToStudents')
        ->assertHasNoErrors()
        ->assertDispatched('course-deployed-to-students')
        ->assertSee('Course has been deployed to students.')
        ->call('deployToStudents')
        ->assertDispatched('course-already-deployed-to-students');

    $course->refresh();
    $firstEnrollment->refresh();
    $secondEnrollment->refresh();

    expect($course->state)->toBe(CourseState::DEPLOYED_TO_STUDENTS)
        ->and($course->state)->not->toBe(CourseState::ACTIVE)
        ->and($course->deployed_to_students_at)->not->toBeNull()
        ->and($firstEnrollment->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($secondEnrollment->state)->toBe(EnrollmentState::ASSIGNED);

    Notification::assertSentToTimes($firstEnrollment->user, CourseDeployedToStudents::class, 1);
    Notification::assertSentToTimes($secondEnrollment->user, CourseDeployedToStudents::class, 1);

    $batchIds = [];

    foreach ([$firstEnrollment, $secondEnrollment] as $enrollment) {
        Notification::assertSentTo(
            $enrollment->user,
            CourseDeployedToStudents::class,
            function (CourseDeployedToStudents $notification) use (&$batchIds): bool {
                $batchIds[] = $notification->batchId;

                return filled($notification->batchId)
                    && $notification->afterCommit === true;
            }
        );
    }

    $deploymentActivity = Activity::query()
        ->where('log_name', 'student_deployment')
        ->where('subject_type', Course::class)
        ->where('subject_id', $course->id)
        ->firstOrFail();

    expect($batchIds)->toHaveCount(2)
        ->and($batchIds[0])->toBe($batchIds[1])
        ->and($deploymentActivity->properties->get('batch_id'))->toBe($batchIds[0])
        ->and($deploymentActivity->properties->get('notified_student_count'))->toBe(2)
        ->and($deploymentActivity->properties->get('source'))->toBe('deploy_to_students')
        ->and(Activity::query()->where('log_name', 'student_deployment')->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'course_state')->where('properties->new_state', CourseState::DEPLOYED_TO_STUDENTS->value)->exists())->toBeTrue()
        ->and(DB::table('engine_results')->count())->toBe(0)
        ->and(DB::getSchemaBuilder()->hasTable('course_decisions'))->toBeFalse()
        ->and(DB::getSchemaBuilder()->hasTable('certifications'))->toBeFalse();
});

it('enforces deploy authorization and state security boundaries', function () {
    Notification::fake();

    $faculty = batch3DeployUser(['name' => 'Boundary Faculty'], RoleName::FACULTY);
    $coFaculty = batch3DeployUser(['name' => 'Boundary Co Faculty'], RoleName::FACULTY);
    $unassignedFaculty = batch3DeployUser([], RoleName::FACULTY);
    $student = batch3DeployUser([], RoleName::STUDENT);
    $admin = batch3DeployUser([], RoleName::ADMIN);
    $course = batch3DeployCourse();
    batch3DeployAssignFaculty($course, $faculty);
    batch3DeployAssignFaculty($course, $coFaculty, 'co');
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $enrollment = batch3DeployAssignedEnrollment($course, $firm, batch3DeployUser([], RoleName::STUDENT));

    foreach ([$unassignedFaculty, $student, $admin] as $user) {
        Livewire::actingAs($user)
            ->test(FirmManager::class, ['course' => $course])
            ->assertForbidden();
    }

    $earlyCourse = batch3DeployCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    batch3DeployAssignFaculty($earlyCourse, $faculty);
    $earlyFirm = Firm::factory()->for($earlyCourse)->create(['firm_number' => 1]);
    batch3DeployAssignedEnrollment($earlyCourse, $earlyFirm, batch3DeployUser([], RoleName::STUDENT));

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $earlyCourse])
        ->call('deployToStudents')
        ->assertHasErrors(['deployToStudents']);

    Livewire::actingAs($coFaculty)
        ->test(FirmManager::class, ['course' => $course])
        ->call('deployToStudents')
        ->assertHasNoErrors();

    expect($course->fresh()->state)->toBe(CourseState::DEPLOYED_TO_STUDENTS)
        ->and($earlyCourse->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED)
        ->and($enrollment->fresh()->state)->toBe(EnrollmentState::ASSIGNED);
});

