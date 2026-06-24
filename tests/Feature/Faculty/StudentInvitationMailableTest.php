<?php

use App\Mail\StudentInvitation;
use App\Models\Course;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function studentInvitationMailableScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentInvitationMailableCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => studentInvitationMailableScenario()->id,
        'name' => 'Student Invite Finance Lab',
    ], $attributes));
}

function studentInvitationMailableInvitation(array $attributes = []): Invitation
{
    $faculty = User::factory()->create(['name' => 'Professor Ada Lovelace']);
    $course = studentInvitationMailableCourse();

    return Invitation::factory()->forCourse($course)->sentBy($faculty)->create(array_merge([
        'email' => 'student@example.edu',
        'token' => 'abc123studentinvitationtoken0000000000xy',
        'expires_at' => now()->addDays(7)->setTime(9, 30),
    ], $attributes));
}

it('uses the exact student invitation subject and queues the mailable', function () {
    $mailable = new StudentInvitation(studentInvitationMailableInvitation());

    expect($mailable)->toBeInstanceOf(ShouldQueue::class)
        ->and($mailable->envelope()->subject)->toBe("You're invited to join a FLEXEE course");
});

it('renders institution course faculty student expiration and token link', function () {
    config([
        'flexee.invitation_base_domain' => 'flexee.test',
        'flexee.invitation_scheme' => 'http',
    ]);

    $invitation = studentInvitationMailableInvitation();
    $rendered = (new StudentInvitation($invitation))->render();

    expect($rendered)->toContain($invitation->course->institution->name)
        ->and($rendered)->toContain('Student Invite Finance Lab')
        ->and($rendered)->toContain($invitation->course->session_code)
        ->and($rendered)->toContain('Professor Ada Lovelace')
        ->and($rendered)->toContain('student@example.edu')
        ->and($rendered)->toContain($invitation->expires_at->format('F j, Y'))
        ->and($rendered)->toContain("http://cf.flexee.test/invitations/{$invitation->token}")
        ->and($rendered)->toContain('Use the secure invitation link below to continue');
});

it('generates local test magic links from course product subdomain and config', function () {
    config([
        'flexee.invitation_base_domain' => 'flexee.test',
        'flexee.invitation_scheme' => 'http',
    ]);

    $invitation = studentInvitationMailableInvitation([
        'token' => 'local-token-for-flexee-student-invite-01',
    ]);

    expect($invitation->generateMagicLinkUrl())
        ->toBe('http://cf.flexee.test/invitations/local-token-for-flexee-student-invite-01');
});

it('generates production magic links from config overrides', function () {
    config([
        'flexee.invitation_base_domain' => 'flexee.org',
        'flexee.invitation_scheme' => 'https',
    ]);

    $invitation = studentInvitationMailableInvitation([
        'token' => 'prod-token-for-flexee-student-invite-1',
    ]);

    expect($invitation->generateMagicLinkUrl())
        ->toBe('https://cf.flexee.org/invitations/prod-token-for-flexee-student-invite-1');
});

it('does not send mail while constructing or rendering the mailable', function () {
    Mail::fake();

    $mailable = new StudentInvitation(studentInvitationMailableInvitation());
    $mailable->render();

    Mail::assertNothingSent();
});




