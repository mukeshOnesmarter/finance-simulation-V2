<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Mail\StudentInvitation;
use App\Livewire\Faculty\Courses\Invitations\InvitationManager;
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

function facultyInvitationManagerUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyInvitationManagerScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyInvitationManagerCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyInvitationManagerScenario()->id,
        'name' => 'Invitation Manager Course',
        'state' => CourseState::DEPLOYED_TO_FACULTY,
        'deployed_to_faculty_at' => now(),
    ], $attributes));
}

function facultyInvitationManagerAssign(Course $course, User $faculty, string $role = 'primary'): void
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

it('allows assigned primary co faculty and assigned multi-role faculty to access invitation manager', function () {
    $primary = facultyInvitationManagerUser(RoleName::FACULTY);
    $coFaculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $multiRole = facultyInvitationManagerUser(RoleName::ADMIN, RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    facultyInvitationManagerAssign($course, $primary, 'primary');
    facultyInvitationManagerAssign($course, $coFaculty, 'co');
    facultyInvitationManagerAssign($course, $multiRole, 'co');

    foreach ([$primary, $coFaculty, $multiRole] as $user) {
        $this->actingAs($user)
            ->get(route('faculty.courses.invitations', $course))
            ->assertOk()
            ->assertSee('Invitation Management')
            ->assertSee('Invitation Manager Course');
    }
});

it('renders an empty invitation state', function () {
    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    facultyInvitationManagerAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertOk()
        ->assertSee('No invitations have been created for this course yet.');
});

it('renders existing invitations with pending accepted expired and superseded statuses', function () {
    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $sender = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    facultyInvitationManagerAssign($course, $faculty);

    $replacement = Invitation::factory()->forCourse($course)->sentBy($sender)->create([
        'email' => 'replacement@example.edu',
        'expires_at' => now()->addDays(7),
    ]);
    Invitation::factory()->forCourse($course)->sentBy($sender)->create([
        'email' => 'pending@example.edu',
        'expires_at' => now()->addDays(7),
        'used_at' => null,
        'superseded_at' => null,
    ]);
    Invitation::factory()->forCourse($course)->sentBy($sender)->create([
        'email' => 'accepted@example.edu',
        'expires_at' => now()->addDays(7),
        'used_at' => now(),
    ]);
    Invitation::factory()->forCourse($course)->sentBy($sender)->create([
        'email' => 'expired@example.edu',
        'expires_at' => now()->subMinute(),
        'used_at' => null,
        'superseded_at' => null,
    ]);
    Invitation::factory()->forCourse($course)->sentBy($sender)->create([
        'email' => 'superseded@example.edu',
        'expires_at' => now()->addDays(7),
        'superseded_at' => now(),
        'superseded_by_invitation_id' => $replacement->id,
    ]);
    Invitation::factory()->forCourse($course)->create([
        'email' => 'system@example.edu',
        'sent_by_faculty_id' => null,
    ]);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertSee('pending@example.edu')
        ->assertSee('accepted@example.edu')
        ->assertSee('expired@example.edu')
        ->assertSee('superseded@example.edu')
        ->assertSee('pending')
        ->assertSee('accepted')
        ->assertSee('expired')
        ->assertSee('superseded')
        ->assertSee($sender->name)
        ->assertSee($sender->email)
        ->assertSee('System');
});

it('displays enrollment counts by state', function () {
    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    $firm = Firm::factory()->for($course)->create();
    facultyInvitationManagerAssign($course, $faculty);

    Enrollment::factory()->for($course)->create(['state' => EnrollmentState::INVITED]);
    Enrollment::factory()->for($course)->create(['state' => EnrollmentState::ENROLLED]);
    Enrollment::factory()->for($course)->create([
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
    ]);
    Enrollment::factory()->for($course)->create(['state' => EnrollmentState::ACTIVE]);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertSee('Invited')
        ->assertSee('Enrolled')
        ->assertSee('Assigned')
        ->assertSee('Active')
        ->assertSee('1');
});


it('shows recent invitation and enrollment activity with safe empty state', function () {
    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    facultyInvitationManagerAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertSee('Recent Invitation Activity')
        ->assertSee('No recent invitation or enrollment activity yet.');

    $invitation = Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'activity@example.edu',
    ]);
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => null,
        'state' => EnrollmentState::INVITED,
    ]);

    activity('invitation')->performedOn($invitation)->causedBy($faculty)->log('invitation sent');
    $systemActivity = activity('enrollment_state')->performedOn($enrollment)->log('state transitioned');
    $systemActivity->forceFill(['causer_type' => null, 'causer_id' => null])->save();

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertSee('invitation sent')
        ->assertSee('state transitioned')
        ->assertSee($faculty->name)
        ->assertSee('System');
});

it('shows resend action only for expired invitations', function () {
    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    facultyInvitationManagerAssign($course, $faculty);

    $replacement = Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'replacement-action@example.edu',
    ]);
    Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'expired-action@example.edu',
        'expires_at' => now()->subMinute(),
        'used_at' => null,
        'superseded_at' => null,
    ]);
    Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'pending-action@example.edu',
        'expires_at' => now()->addDays(7),
        'used_at' => null,
        'superseded_at' => null,
    ]);
    Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'accepted-action@example.edu',
        'used_at' => now(),
    ]);
    Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'superseded-action@example.edu',
        'superseded_at' => now(),
        'superseded_by_invitation_id' => $replacement->id,
    ]);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertSee('expired-action@example.edu')
        ->assertSee('Resend')
        ->assertSee('Not available');
});

it('resends expired invitations by creating a new invitation and superseding the old one', function () {
    Carbon::setTestNow('2026-05-19 16:00:00');
    Mail::fake();

    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    facultyInvitationManagerAssign($course, $faculty);
    $oldInvitation = Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'expired-resend@example.edu',
        'token' => 'old-expired-resend-token',
        'expires_at' => now()->subDay(),
        'used_at' => null,
        'superseded_at' => null,
    ]);
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => null,
        'state' => EnrollmentState::INVITED,
    ]);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->call('resendExpiredInvitation', $oldInvitation->id)
        ->assertHasNoErrors();

    $oldInvitation->refresh();
    $newInvitation = Invitation::query()
        ->where('course_id', $course->id)
        ->where('email', 'expired-resend@example.edu')
        ->whereKeyNot($oldInvitation->id)
        ->sole();

    expect($newInvitation->token)->not->toBe('old-expired-resend-token')
        ->and(strlen($newInvitation->token))->toBe(40)
        ->and($newInvitation->expires_at->between(now()->addDays(7)->subSecond(), now()->addDays(7)->addSecond()))->toBeTrue()
        ->and($newInvitation->sent_by_faculty_id)->toBe($faculty->id)
        ->and($oldInvitation->token)->toBe('old-expired-resend-token')
        ->and($oldInvitation->superseded_at)->not->toBeNull()
        ->and($oldInvitation->superseded_by_invitation_id)->toBe($newInvitation->id)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(1)
        ->and($enrollment->fresh()->state)->toBe(EnrollmentState::INVITED)
        ->and($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED);

    Mail::assertQueued(StudentInvitation::class, fn (StudentInvitation $mail) => $mail->invitation->is($newInvitation));

    $activity = Activity::query()
        ->where('log_name', 'invitation')
        ->where('description', 'invitation resent')
        ->firstOrFail();

    expect($activity->subject_id)->toBe((string) $newInvitation->id)
        ->and($activity->causer_id)->toBe($faculty->id)
        ->and($activity->properties->get('old_invitation_id'))->toBe($oldInvitation->id)
        ->and($activity->properties->get('new_invitation_id'))->toBe($newInvitation->id)
        ->and($activity->properties->get('course_id'))->toBe($course->id)
        ->and($activity->properties->get('email'))->toBe('expired-resend@example.edu')
        ->and($activity->properties->get('source'))->toBe('resend_expired');
});

it('rejects resend for non expired invitations without side effects', function () {
    Mail::fake();

    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    facultyInvitationManagerAssign($course, $faculty);
    $pendingInvitation = Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'pending-resend@example.edu',
        'expires_at' => now()->addDays(7),
    ]);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->call('resendExpiredInvitation', $pendingInvitation->id)
        ->assertHasErrors(['email']);

    Mail::assertNothingQueued();

    expect(Invitation::query()->where('course_id', $course->id)->count())->toBe(1)
        ->and($pendingInvitation->fresh()->superseded_at)->toBeNull()
        ->and(Activity::query()->where('description', 'invitation resent')->count())->toBe(0);
});

it('renders single invitation and bulk CSV sections without side effects on initial load', function () {
    Mail::fake();

    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    facultyInvitationManagerAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertSee('Send invitation')
        ->assertSee('Upload CSV')
        ->assertSee('Upload up to 500 rows with an email column and optional name column.')
        ->assertSee('Sends one queued student invitation and creates an invited enrollment record.');

    Mail::assertNothingSent();

    expect(Invitation::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(DB::table('engine_results')->count())->toBe(0);
});

it('links from faculty course detail to invitations for deployed or later courses only', function () {
    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $deployedCourse = facultyInvitationManagerCourse(['name' => 'Deployed Link Course']);
    $setupCourse = facultyInvitationManagerCourse([
        'name' => 'Setup Course',
        'state' => CourseState::FACULTY_ASSIGNED,
    ]);
    facultyInvitationManagerAssign($deployedCourse, $faculty);
    facultyInvitationManagerAssign($setupCourse, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $deployedCourse))
        ->assertOk()
        ->assertSee('Manage invitations')
        ->assertSee(route('faculty.courses.invitations', $deployedCourse), false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $setupCourse))
        ->assertOk()
        ->assertDontSee('Manage invitations');
});

it('lets assigned faculty send one invitation and creates the required records', function () {
    Carbon::setTestNow('2026-05-19 15:30:00');
    Mail::fake();

    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    facultyInvitationManagerAssign($course, $faculty);
    $userCountBeforeSend = User::query()->count();

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('email', '  STUDENT@Example.EDU  ')
        ->call('sendInvitation')
        ->assertHasNoErrors();

    $invitation = Invitation::query()->where('course_id', $course->id)->sole();
    $enrollment = Enrollment::query()->where('course_id', $course->id)->sole();

    expect($invitation->email)->toBe('student@example.edu')
        ->and(strlen($invitation->token))->toBe(40)
        ->and($invitation->expires_at->between(now()->addDays(7)->subSecond(), now()->addDays(7)->addSecond()))->toBeTrue()
        ->and($invitation->sent_at)->not->toBeNull()
        ->and($invitation->sent_by_faculty_id)->toBe($faculty->id)
        ->and($enrollment->user_id)->toBeNull()
        ->and($enrollment->invitation_id)->toBe($invitation->id)
        ->and($enrollment->state)->toBe(EnrollmentState::INVITED)
        ->and($enrollment->invited_at)->not->toBeNull()
        ->and($enrollment->invited_by_faculty_id)->toBe($faculty->id)
        ->and(User::query()->count())->toBe($userCountBeforeSend)
        ->and(Firm::query()->count())->toBe(0)
        ->and(DB::table('engine_results')->count())->toBe(0);

    Mail::assertQueued(StudentInvitation::class, fn (StudentInvitation $mail) => $mail->invitation->is($invitation) && $mail->afterCommit === true);

    $activity = Activity::query()->where('log_name', 'invitation')->where('subject_id', (string) $invitation->id)->firstOrFail();

    expect($activity->description)->toBe('invitation sent')
        ->and($activity->causer_id)->toBe($faculty->id)
        ->and($activity->properties->get('course_id'))->toBe($course->id)
        ->and($activity->properties->get('email'))->toBe('student@example.edu')
        ->and($activity->properties->get('source'))->toBe('single_send');

});

it('advances the course from deployed to faculty when the first invitation is sent', function () {
    Mail::fake();

    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse(['state' => CourseState::DEPLOYED_TO_FACULTY]);
    facultyInvitationManagerAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('email', 'first@example.edu')
        ->call('sendInvitation');

    $course->refresh();

    expect($course->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED);

    $activity = Activity::query()
        ->where('log_name', 'course_state')
        ->where('subject_id', $course->id)
        ->latest('id')
        ->firstOrFail();

    expect($activity->properties->get('old_state'))->toBe(CourseState::DEPLOYED_TO_FACULTY->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseState::FACULTY_STUDENTS_INVITED->value)
        ->and($activity->properties->get('reason'))->toBe('First student invitation sent');
});

it('does not create duplicate course state transitions for later invitations', function () {
    Mail::fake();

    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    facultyInvitationManagerAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('email', 'second@example.edu')
        ->call('sendInvitation');

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED)
        ->and(Activity::query()->where('log_name', 'course_state')->where('subject_id', $course->id)->count())->toBe(0)
        ->and(Invitation::query()->where('course_id', $course->id)->count())->toBe(1)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(1);
});

it('blocks duplicate active invitations without side effects', function () {
    Mail::fake();

    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    facultyInvitationManagerAssign($course, $faculty);
    Invitation::factory()->forCourse($course)->sentBy($faculty)->create([
        'email' => 'student@example.edu',
        'expires_at' => now()->addDays(7),
        'used_at' => null,
        'superseded_at' => null,
    ]);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('email', ' STUDENT@example.edu ')
        ->call('sendInvitation')
        ->assertHasErrors(['email']);

    Mail::assertNothingQueued();

    expect(Invitation::query()->where('course_id', $course->id)->count())->toBe(1)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and($course->fresh()->state)->toBe(CourseState::DEPLOYED_TO_FACULTY)
        ->and(Activity::query()->where('log_name', 'invitation')->count())->toBe(0)
        ->and(Activity::query()->where('log_name', 'course_state')->count())->toBe(0);
});

it('allows expired superseded and used invitations with the same email to be reinvited', function (array $existingAttributes) {
    Mail::fake();

    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    facultyInvitationManagerAssign($course, $faculty);

    $replacement = Invitation::factory()->forCourse($course)->sentBy($faculty)->create(['email' => 'replacement@example.edu']);
    $attributes = array_merge([
        'email' => 'student@example.edu',
        'expires_at' => now()->addDays(7),
        'used_at' => null,
        'superseded_at' => null,
    ], $existingAttributes);

    if (($attributes['superseded_by_invitation_id'] ?? null) === 'replacement') {
        $attributes['superseded_by_invitation_id'] = $replacement->id;
    }

    Invitation::factory()->forCourse($course)->sentBy($faculty)->create($attributes);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('email', 'student@example.edu')
        ->call('sendInvitation')
        ->assertHasNoErrors();

    expect(Invitation::query()->where('course_id', $course->id)->where('email', 'student@example.edu')->count())->toBe(2)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(1);

    Mail::assertQueued(StudentInvitation::class);
})->with([
    'expired' => [[
        'expires_at' => now()->subDay(),
    ]],
    'superseded' => [[
        'superseded_at' => now()->subHour(),
        'superseded_by_invitation_id' => 'replacement',
    ]],
    'used' => [[
        'used_at' => now()->subHour(),
    ]],
]);

it('validates invitation email before sending', function () {
    Mail::fake();

    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse();
    facultyInvitationManagerAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('email', 'not-an-email')
        ->call('sendInvitation')
        ->assertHasErrors(['email']);

    Mail::assertNothingQueued();

    expect(Invitation::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(0);
});

it('does not allow invitations before the course is deployed to faculty', function () {
    Mail::fake();

    $faculty = facultyInvitationManagerUser(RoleName::FACULTY);
    $course = facultyInvitationManagerCourse(['state' => CourseState::FACULTY_ASSIGNED]);
    facultyInvitationManagerAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->set('email', 'early@example.edu')
        ->call('sendInvitation')
        ->assertHasErrors(['email']);

    Mail::assertNothingQueued();

    expect(Invitation::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(Enrollment::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and($course->fresh()->state)->toBe(CourseState::FACULTY_ASSIGNED);
});
