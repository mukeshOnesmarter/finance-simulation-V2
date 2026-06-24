<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function registrationScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function registrationCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => registrationScenario()->id,
        'name' => 'Invitation Registration Course',
        'state' => CourseState::FACULTY_STUDENTS_INVITED,
    ], $attributes));
}

function registrationInvitation(array $invitationAttributes = [], bool $withEnrollment = true): Invitation
{
    $faculty = User::factory()->create(['name' => 'Professor Registration']);
    $faculty->assignRole(RoleName::FACULTY->value);
    $course = registrationCourse();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);

    $invitation = Invitation::factory()->forCourse($course)->sentBy($faculty)->create(array_merge([
        'email' => 'invited.registration@example.edu',
        'token' => 'registration-token-1234567890abcdef',
        'expires_at' => now()->addDays(7),
        'used_at' => null,
        'superseded_at' => null,
    ], $invitationAttributes));

    if ($withEnrollment) {
        Enrollment::factory()->forCourse($course)->create([
            'user_id' => null,
            'invitation_id' => $invitation->id,
            'state' => EnrollmentState::INVITED,
            'invited_at' => now()->subMinute(),
            'invited_by_faculty_id' => $faculty->id,
        ]);
    }

    return $invitation;
}

function registrationPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Invited Student',
        'email' => 'attacker@example.edu',
        'password' => 'Correct-Horse-Battery-Staple-48',
        'password_confirmation' => 'Correct-Horse-Battery-Staple-48',
    ], $overrides);
}

it('shows the registration form for a valid invitation token with read only email', function () {
    $invitation = registrationInvitation();

    $this->get("/invitations/{$invitation->token}/register")
        ->assertOk()
        ->assertSee('Create your student account')
        ->assertSee($invitation->email)
        ->assertSee('readonly', false)
        ->assertSee($invitation->course->name)
        ->assertSee($invitation->course->institution->name);
});

it('blocks invalid expired used and superseded tokens from the registration form', function (string $token, array $attributes) {
    $invitation = $token === 'missing-token'
        ? null
        : registrationInvitation($attributes);

    $actualToken = $invitation?->token ?? $token;

    $this->get("/invitations/{$actualToken}/register")
        ->assertOk()
        ->assertSee('Invitation unavailable')
        ->assertDontSee('Invitation Registration Course')
        ->assertDontSee('invited.registration@example.edu');
})->with([
    'missing' => ['missing-token', []],
    'expired' => ['expired-token', ['expires_at' => now()->subMinute()]],
    'used' => ['used-token', ['used_at' => now()->subMinute()]],
    'superseded' => ['superseded-token', ['superseded_at' => now()->subMinute()]],
]);

it('registers a student from an invitation and redirects to the holding page', function () {
    $invitation = registrationInvitation();

    $this->post("/invitations/{$invitation->token}/register", registrationPayload([
        'email' => 'override@example.edu',
    ]))
        ->assertRedirect('/student/holding');

    $user = User::query()->where('email', $invitation->email)->firstOrFail();
    $enrollment = Enrollment::query()->where('course_id', $invitation->course_id)->firstOrFail();

    expect($user->name)->toBe('Invited Student')
        ->and(Hash::check('Correct-Horse-Battery-Staple-48', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->hasRole(RoleName::STUDENT->value))->toBeTrue()
        ->and(User::query()->where('email', 'override@example.edu')->exists())->toBeFalse()
        ->and($enrollment->user_id)->toBe($user->id)
        ->and($enrollment->invitation_id)->toBe($invitation->id)
        ->and($enrollment->state)->toBe(EnrollmentState::ENROLLED)
        ->and($enrollment->registered_at)->not->toBeNull()
        ->and($invitation->fresh()->used_at)->not->toBeNull();

    $this->assertAuthenticatedAs($user);
});

it('links registration to the exact invitation enrollment instead of a FIFO pending enrollment', function () {
    $invitation = registrationInvitation();
    $otherInvitation = Invitation::factory()->forCourse($invitation->course)->create([
        'email' => 'older.pending@example.edu',
        'expires_at' => now()->addDays(7),
    ]);
    $olderPendingEnrollment = Enrollment::factory()->forCourse($invitation->course)->create([
        'user_id' => null,
        'invitation_id' => $otherInvitation->id,
        'state' => EnrollmentState::INVITED,
        'invited_at' => now()->subHour(),
    ]);

    $this->post("/invitations/{$invitation->token}/register", registrationPayload())
        ->assertRedirect('/student/holding');

    $user = User::query()->where('email', $invitation->email)->firstOrFail();
    $exactEnrollment = Enrollment::query()->where('invitation_id', $invitation->id)->firstOrFail();

    expect($exactEnrollment->user_id)->toBe($user->id)
        ->and($exactEnrollment->state)->toBe(EnrollmentState::ENROLLED)
        ->and($olderPendingEnrollment->fresh()->user_id)->toBeNull()
        ->and($olderPendingEnrollment->fresh()->state)->toBe(EnrollmentState::INVITED);
});

it('redirects the old student holding page to the student dashboard', function () {
    $student = User::factory()->create(['email_verified_at' => now()]);
    $student->assignRole(RoleName::STUDENT->value);

    $this->actingAs($student)
        ->get('/student/holding')
        ->assertRedirect(route('student.dashboard', absolute: false));
});

it('blocks registration when a user already exists for the invitation email', function () {
    $invitation = registrationInvitation();
    User::factory()->create(['email' => $invitation->email]);

    $this->from("/invitations/{$invitation->token}/register")
        ->post("/invitations/{$invitation->token}/register", registrationPayload())
        ->assertRedirect("/invitations/{$invitation->token}/register")
        ->assertSessionHasErrors('email');

    expect(Enrollment::query()->where('course_id', $invitation->course_id)->first()->user_id)->toBeNull()
        ->and($invitation->fresh()->used_at)->toBeNull();
});

it('does not create partial registration records when validation fails', function () {
    $invitation = registrationInvitation();
    $userCount = User::query()->count();
    $enrollment = Enrollment::query()->where('course_id', $invitation->course_id)->firstOrFail();

    $this->post("/invitations/{$invitation->token}/register", registrationPayload([
        'name' => '',
        'password_confirmation' => 'not-matching',
    ]))->assertSessionHasErrors(['name', 'password']);

    expect(User::query()->count())->toBe($userCount)
        ->and($enrollment->fresh()->user_id)->toBeNull()
        ->and($enrollment->fresh()->state)->toBe(EnrollmentState::INVITED)
        ->and($invitation->fresh()->used_at)->toBeNull();
});

it('rolls back user creation when no pending enrollment can be linked', function () {
    $invitation = registrationInvitation(withEnrollment: false);

    $this->from("/invitations/{$invitation->token}/register")
        ->post("/invitations/{$invitation->token}/register", registrationPayload())
        ->assertRedirect("/invitations/{$invitation->token}/register")
        ->assertSessionHasErrors('email');

    expect(User::query()->where('email', $invitation->email)->exists())->toBeFalse()
        ->and($invitation->fresh()->used_at)->toBeNull();
});


it('blocks post registration for invalid invitations without side effects', function () {
    $invitation = registrationInvitation(['expires_at' => now()->subMinute()]);
    $userCount = User::query()->count();
    $enrollment = Enrollment::query()->where('course_id', $invitation->course_id)->firstOrFail();

    $this->post("/invitations/{$invitation->token}/register", registrationPayload())
        ->assertOk()
        ->assertSee('Invitation unavailable');

    expect(User::query()->count())->toBe($userCount)
        ->and($enrollment->fresh()->user_id)->toBeNull()
        ->and($invitation->fresh()->used_at)->toBeNull();
});

it('does not restrict registration routes to a specific subdomain', function () {
    $invitation = registrationInvitation();

    $this->get("http://cf.flexee.test/invitations/{$invitation->token}/register")
        ->assertOk()
        ->assertSee('Create your student account');

    $this->get("http://admin.flexee.test/invitations/{$invitation->token}/register")
        ->assertOk()
        ->assertSee('Create your student account');
});

it('applies registration throttle middleware and registers the configurable limiter', function () {
    $getRoute = Route::getRoutes()->getByName('invitations.register');
    $postRoute = Route::getRoutes()->getByName('invitations.register.store');

    expect($getRoute)->not->toBeNull()
        ->and($getRoute->gatherMiddleware())->toContain('throttle:invitation-registration')
        ->and($postRoute)->not->toBeNull()
        ->and($postRoute->gatherMiddleware())->toContain('throttle:invitation-registration')
        ->and(RateLimiter::limiter('invitation-registration'))->not->toBeNull();
});

it('does not create firm deploy engine or certification side effects', function () {
    $invitation = registrationInvitation();

    $this->post("/invitations/{$invitation->token}/register", registrationPayload())
        ->assertRedirect('/student/holding');

    expect(Firm::query()->where('course_id', $invitation->course_id)->exists())->toBeFalse()
        ->and($invitation->course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED);
});

