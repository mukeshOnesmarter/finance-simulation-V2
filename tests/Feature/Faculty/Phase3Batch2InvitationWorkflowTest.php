<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\Invitations\InvitationManager;
use App\Mail\StudentInvitation;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase3Batch2WorkflowFaculty(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase3Batch2WorkflowScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase3Batch2WorkflowCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => phase3Batch2WorkflowScenario()->id,
        'name' => 'Phase 3 Batch 2 Course',
        'state' => CourseState::DEPLOYED_TO_FACULTY,
        'deployed_to_faculty_at' => now(),
    ], $attributes));
}

function phase3Batch2WorkflowAssign(Course $course, User $faculty, string $role = 'primary'): void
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

function phase3Batch2WorkflowCsv(string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('students.csv', $contents);
}

it('proves the full single invitation flow end to end', function () {
    Mail::fake();

    $faculty = phase3Batch2WorkflowFaculty(RoleName::FACULTY);
    $course = phase3Batch2WorkflowCourse();
    phase3Batch2WorkflowAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('email', ' Student.One@Example.EDU ')
        ->call('sendInvitation')
        ->assertHasNoErrors()
        ->assertSee('student.one@example.edu')
        ->assertSee('pending');

    $course->refresh();
    $invitation = Invitation::query()->where('course_id', $course->id)->sole();
    $enrollment = Enrollment::query()->where('course_id', $course->id)->sole();

    expect($invitation->email)->toBe('student.one@example.edu')
        ->and($enrollment->state)->toBe(EnrollmentState::INVITED)
        ->and($enrollment->user_id)->toBeNull()
        ->and($course->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED);

    Mail::assertQueued(StudentInvitation::class, fn (StudentInvitation $mail) => $mail->invitation->is($invitation));

    $this->get("/invitations/{$invitation->token}")
        ->assertOk()
        ->assertSee($course->name)
        ->assertSee($invitation->email);

    $this->get("/invitations/{$invitation->token}/register")
        ->assertOk()
        ->assertSee('Create your student account')
        ->assertSee($invitation->email);

    $this->post("/invitations/{$invitation->token}/register", [
        'name' => 'Student One',
        'email' => 'override@example.edu',
        'password' => 'Correct-Horse-Battery-Staple-50',
        'password_confirmation' => 'Correct-Horse-Battery-Staple-50',
    ])->assertRedirect('/student/holding');

    $student = User::query()->where('email', 'student.one@example.edu')->firstOrFail();

    expect($student->hasRole(RoleName::STUDENT->value))->toBeTrue()
        ->and($student->email_verified_at)->not->toBeNull()
        ->and(User::query()->where('email', 'override@example.edu')->exists())->toBeFalse()
        ->and($enrollment->fresh()->user_id)->toBe($student->id)
        ->and($enrollment->fresh()->state)->toBe(EnrollmentState::ENROLLED)
        ->and($invitation->fresh()->used_at)->not->toBeNull();

    $this->assertAuthenticatedAs($student);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertSee('student.one@example.edu')
        ->assertSee('accepted')
        ->assertSee('Enrolled');

    expect(Activity::query()->where('log_name', 'invitation')->where('subject_id', (string) $invitation->id)->firstOrFail()->properties->get('source'))->toBe('single_send')
        ->and(Activity::query()->where('log_name', 'course_state')->where('subject_id', $course->id)->exists())->toBeTrue()
        ->and(Activity::query()->where('log_name', 'enrollment_state')->where('subject_id', $enrollment->id)->exists())->toBeTrue();
});

it('proves the bulk CSV invitation flow with row errors duplicates and side-effect boundaries', function () {
    Mail::fake();

    $faculty = phase3Batch2WorkflowFaculty(RoleName::FACULTY);
    $course = phase3Batch2WorkflowCourse();
    phase3Batch2WorkflowAssign($course, $faculty);
    Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'active@example.edu',
        'expires_at' => now()->addDays(7),
        'used_at' => null,
        'superseded_at' => null,
    ]);
    $userCount = User::query()->count();

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('csvFile', phase3Batch2WorkflowCsv("email,name\nvalid1@example.edu,Ada\nnot-an-email,Bad\nVALID1@example.edu,Duplicate\nactive@example.edu,Active\nvalid2@example.edu,Grace\n"))
        ->call('importCsv')
        ->assertHasNoErrors()
        ->assertSee('Created: 2')
        ->assertSee('Skipped: 2')
        ->assertSee('Errors: 1')
        ->assertSee('Invalid email address.')
        ->assertSee('Duplicate email in CSV skipped.')
        ->assertSee('Active invitation already exists for this email; row skipped.');

    expect(Invitation::query()->where('course_id', $course->id)->whereIn('email', ['valid1@example.edu', 'valid2@example.edu'])->count())->toBe(2)
        ->and(Enrollment::query()->where('course_id', $course->id)->where('state', EnrollmentState::INVITED)->count())->toBe(2)
        ->and(User::query()->count())->toBe($userCount)
        ->and(Firm::query()->where('course_id', $course->id)->exists())->toBeFalse()
        ->and(DB::table('engine_results')->count())->toBe(0)
        ->and($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED);

    Mail::assertQueued(StudentInvitation::class, 2);

    $bulkActivities = Activity::query()
        ->where('log_name', 'invitation')
        ->get()
        ->filter(fn (Activity $activity) => $activity->properties->get('source') === 'bulk_csv');

    expect($bulkActivities)->toHaveCount(2)
        ->and(Activity::query()->where('log_name', 'course_state')->where('subject_id', $course->id)->firstOrFail()->properties->get('reason'))
        ->toBe('Bulk invitation import: 2 students invited');
});

it('proves expired invitation resend supersedes safely without duplicate enrollments or state transitions', function () {
    Mail::fake();

    $faculty = phase3Batch2WorkflowFaculty(RoleName::FACULTY);
    $course = phase3Batch2WorkflowCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    phase3Batch2WorkflowAssign($course, $faculty);
    $oldInvitation = Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'expired.integration@example.edu',
        'token' => 'old-integration-resend-token',
        'expires_at' => now()->subDay(),
        'used_at' => null,
        'superseded_at' => null,
    ]);
    Enrollment::factory()->forCourse($course)->create([
        'user_id' => null,
        'state' => EnrollmentState::INVITED,
    ]);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertSee('expired.integration@example.edu')
        ->assertSee('expired')
        ->call('resendExpiredInvitation', $oldInvitation->id)
        ->assertHasNoErrors();

    $newInvitation = Invitation::query()
        ->where('course_id', $course->id)
        ->where('email', 'expired.integration@example.edu')
        ->whereKeyNot($oldInvitation->id)
        ->sole();

    expect($newInvitation->token)->not->toBe($oldInvitation->token)
        ->and($newInvitation->expires_at->isFuture())->toBeTrue()
        ->and($oldInvitation->fresh()->token)->toBe('old-integration-resend-token')
        ->and($oldInvitation->fresh()->superseded_by_invitation_id)->toBe($newInvitation->id)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(1)
        ->and($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED)
        ->and(Activity::query()->where('log_name', 'course_state')->where('subject_id', $course->id)->count())->toBe(0);

    Mail::assertQueued(StudentInvitation::class, fn (StudentInvitation $mail) => $mail->invitation->is($newInvitation));

    expect(Activity::query()->where('log_name', 'invitation')->where('description', 'invitation resent')->firstOrFail()->properties->get('source'))
        ->toBe('resend_expired');
});
