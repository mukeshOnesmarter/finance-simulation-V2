<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Admin\Courses\Wizard\WizardProgress;
use App\Models\Course;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
});

function courseWizardUser(RoleName $role = RoleName::ADMIN): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function wizardCourse(CourseState $state = CourseState::CREATED): Course
{
    return Course::factory()->create(['state' => $state]);
}

it('loads the course setup wizard route for admins', function () {
    $this->actingAs(courseWizardUser())
        ->get(route('admin.courses.create'))
        ->assertOk()
        ->assertSee('Course setup')
        ->assertSee('Save and continue');
});

it('allows created courses to access the quarters step', function () {
    $course = wizardCourse(CourseState::CREATED);

    $this->actingAs(courseWizardUser())
        ->get(route('admin.courses.wizard.quarters', $course))
        ->assertOk()
        ->assertSee('Quarters')
        ->assertSee($course->name);
});

it('redirects created courses away from step three and later to quarters', function (string $routeName) {
    $course = wizardCourse(CourseState::CREATED);

    $this->actingAs(courseWizardUser())
        ->get(route($routeName, $course))
        ->assertRedirect(route('admin.courses.wizard.quarters', $course));
})->with([
    'decisions' => 'admin.courses.wizard.decisions',
    'industry' => 'admin.courses.wizard.industry',
    'faculty' => 'admin.courses.wizard.faculty',
    'deploy' => 'admin.courses.wizard.deploy',
]);

it('allows each configured state to access the next wizard step', function (CourseState $state, string $routeName, string $label) {
    $course = wizardCourse($state);

    $this->actingAs(courseWizardUser())
        ->get(route($routeName, $course))
        ->assertOk()
        ->assertSee($label)
        ->assertSee($state->value);
})->with([
    'quarters configured' => [CourseState::QUARTERS_CONFIGURED, 'admin.courses.wizard.decisions', 'Decisions'],
    'decisions configured' => [CourseState::DECISIONS_CONFIGURED, 'admin.courses.wizard.industry', 'Industry'],
    'demand generated' => [CourseState::DEMAND_GENERATED, 'admin.courses.wizard.faculty', 'Faculty'],
    'faculty assigned' => [CourseState::FACULTY_ASSIGNED, 'admin.courses.wizard.deploy', 'Deploy'],
]);

it('redirects configured courses away from inaccessible future steps to their next step', function () {
    $course = wizardCourse(CourseState::QUARTERS_CONFIGURED);

    $this->actingAs(courseWizardUser())
        ->get(route('admin.courses.wizard.industry', $course))
        ->assertRedirect(route('admin.courses.wizard.decisions', $course));
});

it('redirects deployed to faculty courses out of the wizard to the course detail', function () {
    $course = wizardCourse(CourseState::DEPLOYED_TO_FACULTY);

    $this->actingAs(courseWizardUser())
        ->get(route('admin.courses.wizard.deploy', $course))
        ->assertRedirect(route('admin.courses.show', $course));
});

it('denies faculty and students from wizard routes', function (RoleName $role) {
    $course = wizardCourse();

    $this->actingAs(courseWizardUser($role))
        ->get(route('admin.courses.create'))
        ->assertForbidden();

    $this->actingAs(courseWizardUser($role))
        ->get(route('admin.courses.wizard.quarters', $course))
        ->assertForbidden();
})->with([
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);

it('renders wizard progress with enabled available steps and disabled future steps', function () {
    $course = wizardCourse(CourseState::CREATED);

    Livewire::test(WizardProgress::class, [
        'currentStep' => 'quarters',
        'course' => $course,
    ])
        ->assertSee('Step 1')
        ->assertSee('Course setup')
        ->assertSee('Step 2')
        ->assertSee('Quarters')
        ->assertSee('Step 3')
        ->assertSee('Decisions')
        ->assertSee(route('admin.courses.wizard.quarters', $course), false)
        ->assertDontSee(route('admin.courses.wizard.decisions', $course), false);
});

