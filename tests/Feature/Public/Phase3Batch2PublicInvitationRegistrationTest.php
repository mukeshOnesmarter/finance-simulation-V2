<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Enrollment;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase3Batch2PublicScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase3Batch2PublicCourse(): Course
{
    return Course::factory()->create([
        'scenario_id' => phase3Batch2PublicScenario()->id,
        'name' => 'Public Registration Security Course',
        'state' => CourseState::FACULTY_STUDENTS_INVITED,
    ]);
}

function phase3Batch2PublicInvitation(array $attributes = [], bool $withEnrollment = true): Invitation
{
    $faculty = User::factory()->create();
    $faculty->assignRole(RoleName::FACULTY->value);
    $course = phase3Batch2PublicCourse();
    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);

    $invitation = Invitation::factory()->forCourse($course)->sentBy($faculty)->create(array_merge([
        'email' => 'public.student@example.edu',
        'expires_at' => now()->addDays(7),
        'used_at' => null,
        'superseded_at' => null,
    ], $attributes));

    if ($withEnrollment) {
        Enrollment::factory()->forCourse($course)->create([
            'user_id' => null,
            'invitation_id' => $invitation->id,
            'state' => EnrollmentState::INVITED,
            'invited_at' => now(),
            'invited_by_faculty_id' => $faculty->id,
        ]);
    }

    return $invitation;
}

function phase3Batch2PublicRegistrationPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Public Student',
        'email' => 'changed@example.edu',
        'password' => 'Correct-Horse-Battery-Staple-50',
        'password_confirmation' => 'Correct-Horse-Battery-Staple-50',
    ], $overrides);
}

it('blocks invalid expired used and superseded tokens without leaking details', function (array $attributes) {
    $invitation = phase3Batch2PublicInvitation($attributes);

    $this->get("/invitations/{$invitation->token}")
        ->assertOk()
        ->assertSee('Invitation unavailable')
        ->assertDontSee($invitation->course->name)
        ->assertDontSee($invitation->email);

    $this->get("/invitations/{$invitation->token}/register")
        ->assertOk()
        ->assertSee('Invitation unavailable')
        ->assertDontSee($invitation->course->name)
        ->assertDontSee($invitation->email);
})->with([
    'expired' => [['expires_at' => now()->subMinute()]],
    'used' => [['used_at' => now()->subMinute()]],
    'superseded' => [['superseded_at' => now()->subMinute()]],
]);

it('shows a safe page for a missing token without leaking invitation details', function () {
    $this->get('/invitations/not-a-real-token')
        ->assertOk()
        ->assertSee('Invitation unavailable')
        ->assertDontSee('Public Registration Security Course')
        ->assertDontSee('public.student@example.edu');
});

it('prevents invited email override and blocks existing users for this batch', function () {
    $invitation = phase3Batch2PublicInvitation();

    $this->post("/invitations/{$invitation->token}/register", phase3Batch2PublicRegistrationPayload())
        ->assertRedirect('/student/holding');

    $student = User::query()->where('email', $invitation->email)->firstOrFail();

    expect($student->email)->toBe('public.student@example.edu')
        ->and(User::query()->where('email', 'changed@example.edu')->exists())->toBeFalse();

    $secondInvitation = phase3Batch2PublicInvitation(['email' => 'existing@example.edu']);
    User::factory()->create(['email' => 'existing@example.edu']);

    $this->from("/invitations/{$secondInvitation->token}/register")
        ->post("/invitations/{$secondInvitation->token}/register", phase3Batch2PublicRegistrationPayload())
        ->assertRedirect("/invitations/{$secondInvitation->token}/register")
        ->assertSessionHasErrors('email');

    expect($secondInvitation->fresh()->used_at)->toBeNull();
});

it('applies the expected named throttles to invitation landing and registration routes', function () {
    expect(Route::getRoutes()->getByName('invitations.show')->gatherMiddleware())
        ->toContain('throttle:invitation-landing')
        ->and(Route::getRoutes()->getByName('invitations.register')->gatherMiddleware())
        ->toContain('throttle:invitation-registration')
        ->and(Route::getRoutes()->getByName('invitations.register.store')->gatherMiddleware())
        ->toContain('throttle:invitation-registration');
});
