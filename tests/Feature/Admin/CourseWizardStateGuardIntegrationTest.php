<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Admin\Courses\Wizard\DeployStep;
use App\Models\Course;
use App\Models\Firm;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function wizardGuardUser(RoleName $role = RoleName::ADMIN): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function wizardGuardCourse(CourseState $state): Course
{
    return Course::factory()->create([
        'state' => $state,
        'name' => $state->value.' Guard Course',
    ]);
}

it('prevents skipping directly to later wizard steps before prerequisites are complete', function () {
    $admin = wizardGuardUser();
    $created = wizardGuardCourse(CourseState::CREATED);
    $quartersConfigured = wizardGuardCourse(CourseState::QUARTERS_CONFIGURED);
    $decisionsConfigured = wizardGuardCourse(CourseState::DECISIONS_CONFIGURED);
    $demandGenerated = wizardGuardCourse(CourseState::DEMAND_GENERATED);

    $this->actingAs($admin);

    $this->get(route('admin.courses.wizard.decisions', $created))
        ->assertRedirect(route('admin.courses.wizard.quarters', $created));

    $this->get(route('admin.courses.wizard.industry', $quartersConfigured))
        ->assertRedirect(route('admin.courses.wizard.decisions', $quartersConfigured));

    $this->get(route('admin.courses.wizard.faculty', $decisionsConfigured))
        ->assertRedirect(route('admin.courses.wizard.industry', $decisionsConfigured));

    $this->get(route('admin.courses.wizard.deploy', $demandGenerated))
        ->assertRedirect(route('admin.courses.wizard.faculty', $demandGenerated));
});

it('cannot deploy early and does not create deployment side effects', function () {
    Notification::fake();

    $course = wizardGuardCourse(CourseState::DEMAND_GENERATED);

    $this->actingAs(wizardGuardUser());

    $this->get(route('admin.courses.wizard.deploy', $course))
        ->assertRedirect(route('admin.courses.wizard.faculty', $course));

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and($course->refresh()->state)->toBe(CourseState::DEMAND_GENERATED);

    Notification::assertNothingSent();
});

it('deployed courses redirect to detail instead of remaining in the wizard', function () {
    $course = wizardGuardCourse(CourseState::DEPLOYED_TO_FACULTY);

    $this->actingAs(wizardGuardUser())
        ->get(route('admin.courses.wizard.deploy', $course))
        ->assertRedirect(route('admin.courses.show', $course));
});

it('resume routes go to the next incomplete step for each course state', function (CourseState $state, string $routeName) {
    $course = wizardGuardCourse($state);

    $this->actingAs(wizardGuardUser())
        ->get(route('admin.courses.resume', $course))
        ->assertRedirect(route($routeName, $course));
})->with([
    'created' => [CourseState::CREATED, 'admin.courses.wizard.quarters'],
    'quarters configured' => [CourseState::QUARTERS_CONFIGURED, 'admin.courses.wizard.decisions'],
    'decisions configured' => [CourseState::DECISIONS_CONFIGURED, 'admin.courses.wizard.industry'],
    'demand generated' => [CourseState::DEMAND_GENERATED, 'admin.courses.wizard.faculty'],
    'faculty assigned' => [CourseState::FACULTY_ASSIGNED, 'admin.courses.wizard.deploy'],
    'deployed to faculty' => [CourseState::DEPLOYED_TO_FACULTY, 'admin.courses.show'],
]);

it('denies faculty and students from running the admin wizard flow', function (RoleName $role) {
    $course = wizardGuardCourse(CourseState::CREATED);
    $user = wizardGuardUser($role);

    $this->actingAs($user)
        ->get(route('admin.courses.create'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('admin.courses.wizard.quarters', $course))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('admin.courses.resume', $course))
        ->assertForbidden();
})->with([
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);
