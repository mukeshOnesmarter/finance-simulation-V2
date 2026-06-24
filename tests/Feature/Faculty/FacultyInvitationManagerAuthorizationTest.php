<?php

use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\Invitations\InvitationManager;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function facultyInvitationManagerAuthorizationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyInvitationManagerAuthorizationCourse(): Course
{
    $scenario = Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();

    return Course::factory()->create([
        'scenario_id' => $scenario->id,
        'name' => 'Authorization Invitation Course',
    ]);
}

function facultyInvitationManagerAuthorizationAssign(Course $course, User $faculty, string $role = 'primary'): void
{
    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => $role,
        'added_at' => now(),
    ]);
}

it('allows assigned faculty to access invitation manager', function () {
    $faculty = facultyInvitationManagerAuthorizationUser(RoleName::FACULTY);
    $course = facultyInvitationManagerAuthorizationCourse();
    facultyInvitationManagerAuthorizationAssign($course, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.invitations', $course))
        ->assertOk()
        ->assertSee('Invitation Management');

    Livewire::actingAs($faculty)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertOk();
});

it('allows assigned co-faculty to access invitation manager', function () {
    $coFaculty = facultyInvitationManagerAuthorizationUser(RoleName::FACULTY);
    $course = facultyInvitationManagerAuthorizationCourse();
    facultyInvitationManagerAuthorizationAssign($course, $coFaculty, 'co');

    $this->actingAs($coFaculty)
        ->get(route('faculty.courses.invitations', $course))
        ->assertOk();
});

it('denies unassigned faculty', function () {
    $faculty = facultyInvitationManagerAuthorizationUser(RoleName::FACULTY);
    $course = facultyInvitationManagerAuthorizationCourse();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.invitations', $course))
        ->assertForbidden();
});

it('denies students and admin-only users', function (RoleName $role) {
    $user = facultyInvitationManagerAuthorizationUser($role);
    $course = facultyInvitationManagerAuthorizationCourse();

    $this->actingAs($user)
        ->get(route('faculty.courses.invitations', $course))
        ->assertForbidden();
})->with([
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('allows assigned multi-role admin faculty users but only for assigned courses', function () {
    $user = facultyInvitationManagerAuthorizationUser(RoleName::ADMIN, RoleName::FACULTY);
    $assignedCourse = facultyInvitationManagerAuthorizationCourse();
    $unassignedCourse = facultyInvitationManagerAuthorizationCourse();
    facultyInvitationManagerAuthorizationAssign($assignedCourse, $user);

    $this->actingAs($user)
        ->get(route('faculty.courses.invitations', $assignedCourse))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('faculty.courses.invitations', $unassignedCourse))
        ->assertForbidden();
});


it('denies resend attempts for unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = facultyInvitationManagerAuthorizationUser($role);
    $assignedFaculty = facultyInvitationManagerAuthorizationUser(RoleName::FACULTY);
    $course = facultyInvitationManagerAuthorizationCourse();
    facultyInvitationManagerAuthorizationAssign($course, $assignedFaculty);
    $invitation = Invitation::factory()->forCourse($course)->sentBy($assignedFaculty)->create([
        'email' => 'denied-resend@example.edu',
        'expires_at' => now()->subDay(),
    ]);

    Livewire::actingAs($user)
        ->test(InvitationManager::class, ['course' => $course])
        ->assertForbidden();

    expect($invitation->fresh()->superseded_at)->toBeNull();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);
