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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

function bulkStudentInvitationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function bulkStudentInvitationScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function bulkStudentInvitationCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => bulkStudentInvitationScenario()->id,
        'name' => 'Bulk Invitation Course',
        'state' => CourseState::DEPLOYED_TO_FACULTY,
        'deployed_to_faculty_at' => now(),
    ], $attributes));
}

function bulkStudentInvitationAssign(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function bulkStudentInvitationCsv(string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('students.csv', $contents);
}

it('imports valid rows and creates invitations enrollments and queued mail', function () {
    Carbon::setTestNow('2026-05-19 10:00:00');
    Mail::fake();

    $faculty = bulkStudentInvitationUser(RoleName::FACULTY);
    $course = bulkStudentInvitationCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    bulkStudentInvitationAssign($course, $faculty);
    $userCountBeforeImport = User::query()->count();

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('csvFile', bulkStudentInvitationCsv("email,name\n STUDENT1@Example.EDU ,Ada\nstudent2@example.edu,Grace\n"))
        ->call('importCsv')
        ->assertHasNoErrors()
        ->assertSee('Created: 2')
        ->assertSee('Skipped: 0')
        ->assertSee('Errors: 0');

    $invitations = Invitation::query()->where('course_id', $course->id)->get();

    expect($invitations->pluck('email')->sort()->values()->all())
        ->toBe(['student1@example.edu', 'student2@example.edu'])
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(2)
        ->and(Enrollment::query()->where('course_id', $course->id)->whereNull('user_id')->where('state', EnrollmentState::INVITED)->count())->toBe(2)
        ->and(User::query()->count())->toBe($userCountBeforeImport)
        ->and(Firm::query()->count())->toBe(0)
        ->and(DB::table('engine_results')->count())->toBe(0);

    foreach ($invitations as $invitation) {
        expect($invitation->token)->toHaveLength(40)
            ->and($invitation->sent_at)->not->toBeNull()
            ->and($invitation->sent_by_faculty_id)->toBe($faculty->id)
            ->and($invitation->expires_at)->toBeInstanceOf(Carbon::class)
            ->and($invitation->enrollment)->not->toBeNull()
            ->and($invitation->enrollment->state)->toBe(EnrollmentState::INVITED);
    }

    Mail::assertQueued(StudentInvitation::class, 2);

    foreach ($invitations as $invitation) {
        Mail::assertQueued(
            StudentInvitation::class,
            fn (StudentInvitation $mail) => $mail->invitation->is($invitation) && $mail->afterCommit === true,
        );
    }
});

it('skips active duplicates while allowing expired used and superseded invitations', function () {
    Mail::fake();

    $faculty = bulkStudentInvitationUser(RoleName::FACULTY);
    $course = bulkStudentInvitationCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    bulkStudentInvitationAssign($course, $faculty);

    $replacement = Invitation::factory()->forCourse($course)->sentBy($faculty)->create(['email' => 'replacement@example.edu']);
    Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'active@example.edu',
        'expires_at' => now()->addDays(7),
        'used_at' => null,
        'superseded_at' => null,
    ]);
    Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'expired@example.edu',
        'expires_at' => now()->subDay(),
    ]);
    Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'used@example.edu',
        'used_at' => now()->subHour(),
    ]);
    Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'superseded@example.edu',
        'superseded_at' => now()->subHour(),
        'superseded_by_invitation_id' => $replacement->id,
    ]);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('csvFile', bulkStudentInvitationCsv("email\nactive@example.edu\nexpired@example.edu\nused@example.edu\nsuperseded@example.edu\n"))
        ->call('importCsv')
        ->assertHasNoErrors()
        ->assertSee('Created: 3')
        ->assertSee('Skipped: 1')
        ->assertSee('Active invitation already exists for this email; row skipped.');

    expect(Invitation::query()->where('course_id', $course->id)->where('email', 'active@example.edu')->count())->toBe(1)
        ->and(Invitation::query()->where('course_id', $course->id)->where('email', 'expired@example.edu')->count())->toBe(2)
        ->and(Invitation::query()->where('course_id', $course->id)->where('email', 'used@example.edu')->count())->toBe(2)
        ->and(Invitation::query()->where('course_id', $course->id)->where('email', 'superseded@example.edu')->count())->toBe(2)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(3);

    Mail::assertQueued(StudentInvitation::class, 3);
});

it('displays row-level errors and warnings from the import result', function () {
    Mail::fake();

    $faculty = bulkStudentInvitationUser(RoleName::FACULTY);
    $course = bulkStudentInvitationCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    bulkStudentInvitationAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('csvFile', bulkStudentInvitationCsv("email\nvalid@example.edu\nnot-an-email\nVALID@example.edu\n"))
        ->call('importCsv')
        ->assertHasNoErrors()
        ->assertSee('Created: 1')
        ->assertSee('Skipped: 1')
        ->assertSee('Errors: 1')
        ->assertSee('Invalid email address.')
        ->assertSee('Duplicate email in CSV skipped.');

    expect(Invitation::query()->where('course_id', $course->id)->count())->toBe(1)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(1);

    Mail::assertQueued(StudentInvitation::class, 1);
});

it('reports an import-level error when the email column is missing', function () {
    Mail::fake();

    $faculty = bulkStudentInvitationUser(RoleName::FACULTY);
    $course = bulkStudentInvitationCourse();
    bulkStudentInvitationAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('csvFile', bulkStudentInvitationCsv("name\nAda\n"))
        ->call('importCsv')
        ->assertHasNoErrors()
        ->assertSee('Created: 0')
        ->assertSee('Errors: 1')
        ->assertSee('CSV must include an email column.');

    expect(Invitation::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(0);

    Mail::assertNothingQueued();
});



it('enforces the 500 row limit without creating invitations', function () {
    Mail::fake();

    $faculty = bulkStudentInvitationUser(RoleName::FACULTY);
    $course = bulkStudentInvitationCourse();
    bulkStudentInvitationAssign($course, $faculty);
    $rows = collect(range(1, 501))
        ->map(fn (int $number): string => "student{$number}@example.edu")
        ->implode("\n");

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('csvFile', bulkStudentInvitationCsv("email\n{$rows}\n"))
        ->call('importCsv')
        ->assertHasNoErrors()
        ->assertSee('Created: 0')
        ->assertSee('Errors: 1')
        ->assertSee('CSV upload is limited to 500 rows.');

    expect(Invitation::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(0);

    Mail::assertNothingQueued();
});

it('advances deployed courses once with the bulk import reason', function () {
    Mail::fake();

    $faculty = bulkStudentInvitationUser(RoleName::FACULTY);
    $course = bulkStudentInvitationCourse(['state' => CourseState::DEPLOYED_TO_FACULTY]);
    bulkStudentInvitationAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('csvFile', bulkStudentInvitationCsv("email\none@example.edu\ntwo@example.edu\n"))
        ->call('importCsv');

    $course->refresh();
    $activity = Activity::query()->where('log_name', 'course_state')->where('subject_id', $course->id)->firstOrFail();

    expect($course->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED)
        ->and($activity->properties->get('reason'))->toBe('Bulk invitation import: 2 students invited')
        ->and($activity->properties->get('old_state'))->toBe(CourseState::DEPLOYED_TO_FACULTY->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseState::FACULTY_STUDENTS_INVITED->value);
});

it('does not re-transition courses that are already students invited or later', function () {
    Mail::fake();

    $faculty = bulkStudentInvitationUser(RoleName::FACULTY);
    $course = bulkStudentInvitationCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    bulkStudentInvitationAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('csvFile', bulkStudentInvitationCsv("email\nnext@example.edu\n"))
        ->call('importCsv');

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED)
        ->and(Activity::query()->where('log_name', 'course_state')->where('subject_id', $course->id)->count())->toBe(0);
});

it('creates invitation activity logs with bulk csv metadata', function () {
    Mail::fake();

    $faculty = bulkStudentInvitationUser(RoleName::FACULTY);
    $course = bulkStudentInvitationCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    bulkStudentInvitationAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('csvFile', bulkStudentInvitationCsv("email\none@example.edu\ntwo@example.edu\n"))
        ->call('importCsv');

    $activities = Activity::query()->where('log_name', 'invitation')->orderBy('id')->get();

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->properties->get('source'))->toBe('bulk_csv')
        ->and($activities[0]->properties->get('row_number'))->toBe(2)
        ->and($activities[0]->properties->get('batch_id'))->not->toBeEmpty()
        ->and($activities[1]->properties->get('row_number'))->toBe(3);
});

it('denies unassigned faculty students and admin-only users from import access', function (RoleName $role) {
    $user = bulkStudentInvitationUser($role);
    $course = bulkStudentInvitationCourse();

    if ($role === RoleName::FACULTY) {
        $this->actingAs($user)
            ->get(route('faculty.courses.invitations', $course))
            ->assertForbidden();

        return;
    }

    $this->actingAs($user)
        ->get(route('faculty.courses.invitations', $course))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('does not allow bulk import before the course is deployed to faculty', function () {
    Mail::fake();

    $faculty = bulkStudentInvitationUser(RoleName::FACULTY);
    $course = bulkStudentInvitationCourse(['state' => CourseState::FACULTY_ASSIGNED]);
    bulkStudentInvitationAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('csvFile', bulkStudentInvitationCsv("email\nearly@example.edu\n"))
        ->call('importCsv')
        ->assertHasErrors(['csvFile']);

    expect(Invitation::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and($course->fresh()->state)->toBe(CourseState::FACULTY_ASSIGNED);

    Mail::assertNothingQueued();
});
