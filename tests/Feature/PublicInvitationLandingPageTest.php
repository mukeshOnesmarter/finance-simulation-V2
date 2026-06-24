<?php

use App\Enums\CourseState;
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
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function publicInvitationScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function publicInvitationCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => publicInvitationScenario()->id,
        'name' => 'Public Invitation Course',
        'state' => CourseState::FACULTY_STUDENTS_INVITED,
    ], $attributes));
}

function publicInvitationRecord(array $attributes = []): Invitation
{
    $faculty = User::factory()->create(['name' => 'Professor Public']);
    $faculty->assignRole(RoleName::FACULTY->value);
    $course = publicInvitationCourse();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);

    return Invitation::factory()->forCourse($course)->sentBy($faculty)->create(array_merge([
        'email' => 'invited.student@example.edu',
        'token' => 'public-invitation-token-1234567890abcdef',
        'expires_at' => now()->addDays(7),
        'used_at' => null,
        'superseded_at' => null,
    ], $attributes));
}

it('shows the public landing page for a valid token', function () {
    $invitation = publicInvitationRecord();

    $this->get("/invitations/{$invitation->token}")
        ->assertOk()
        ->assertSee('Join Public Invitation Course')
        ->assertSee($invitation->course->institution->name)
        ->assertSee('invited.student@example.edu')
        ->assertSee($invitation->expires_at->format('F j, Y'))
        ->assertSee('Continue Registration')
        ->assertSee("/invitations/{$invitation->token}/register", false);
});

it('is accessible without authentication and by authenticated users', function () {
    $invitation = publicInvitationRecord();
    $user = User::factory()->create();

    $this->get("/invitations/{$invitation->token}")->assertOk();

    $this->actingAs($user)
        ->get("/invitations/{$invitation->token}")
        ->assertOk()
        ->assertSee('Public Invitation Course');
});

it('shows a safe invalid page for a missing token', function () {
    $this->get('/invitations/missing-token')
        ->assertOk()
        ->assertSee('Invitation unavailable')
        ->assertSee('we cannot show invitation details')
        ->assertDontSee('Public Invitation Course')
        ->assertDontSee('invited.student@example.edu');
});

it('shows a safe invalid page for expired used and superseded tokens', function (array $attributes) {
    $invitation = publicInvitationRecord($attributes);

    $this->get("/invitations/{$invitation->token}")
        ->assertOk()
        ->assertSee('Invitation unavailable')
        ->assertDontSee($invitation->course->name)
        ->assertDontSee($invitation->email);
})->with([
    'expired' => [[
        'expires_at' => now()->subMinute(),
    ]],
    'used' => [[
        'used_at' => now()->subMinute(),
    ]],
    'superseded' => [[
        'superseded_at' => now()->subMinute(),
    ]],
]);

it('does not create users link enrollments or mark the invitation used', function () {
    $invitation = publicInvitationRecord();
    $userCount = User::query()->count();
    $enrollmentCount = Enrollment::query()->count();

    $this->get("/invitations/{$invitation->token}")->assertOk();

    expect(User::query()->count())->toBe($userCount)
        ->and(Enrollment::query()->count())->toBe($enrollmentCount)
        ->and($invitation->fresh()->used_at)->toBeNull();
});

it('applies the invitation landing throttle middleware and registers the limiter', function () {
    $route = Route::getRoutes()->getByName('invitations.show');

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('throttle:invitation-landing')
        ->and(RateLimiter::limiter('invitation-landing'))->not->toBeNull();
});

it('uses the configured rate limit per hour', function () {
    config(['flexee.invitation_landing_rate_limit_per_hour' => 2]);

    $invitation = publicInvitationRecord();

    $this->get("/invitations/{$invitation->token}")->assertOk();
    $this->get("/invitations/{$invitation->token}")->assertOk();
    $this->get("/invitations/{$invitation->token}")->assertStatus(429);
});

it('is not subdomain restricted', function () {
    $invitation = publicInvitationRecord();

    $this->get("http://cf.flexee.test/invitations/{$invitation->token}")
        ->assertOk()
        ->assertSee('Public Invitation Course');

    $this->get("http://admin.flexee.test/invitations/{$invitation->token}")
        ->assertOk()
        ->assertSee('Public Invitation Course');
});
