<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Admin\Courses\CourseIndex;
use App\Models\Course;
use App\Models\Firm;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function courseResumeUser(?RoleName $role = RoleName::ADMIN): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

function courseResumeCourse(CourseState $state): Course
{
    return Course::factory()->create([
        'name' => $state->value.' Resume Course',
        'state' => $state,
    ]);
}

it('routes created courses to the quarters step', function () {
    $course = courseResumeCourse(CourseState::CREATED);

    $this->actingAs(courseResumeUser())
        ->get(route('admin.courses.resume', $course))
        ->assertRedirect(route('admin.courses.wizard.quarters', $course));
});

it('routes quarters configured courses to the decisions step', function () {
    $course = courseResumeCourse(CourseState::QUARTERS_CONFIGURED);

    $this->actingAs(courseResumeUser())
        ->get(route('admin.courses.resume', $course))
        ->assertRedirect(route('admin.courses.wizard.decisions', $course));
});

it('routes decisions configured courses to the industry step', function () {
    $course = courseResumeCourse(CourseState::DECISIONS_CONFIGURED);

    $this->actingAs(courseResumeUser())
        ->get(route('admin.courses.resume', $course))
        ->assertRedirect(route('admin.courses.wizard.industry', $course));
});

it('routes demand generated courses to the faculty step', function () {
    $course = courseResumeCourse(CourseState::DEMAND_GENERATED);

    $this->actingAs(courseResumeUser())
        ->get(route('admin.courses.resume', $course))
        ->assertRedirect(route('admin.courses.wizard.faculty', $course));
});

it('routes faculty assigned courses to the deploy step', function () {
    $course = courseResumeCourse(CourseState::FACULTY_ASSIGNED);

    $this->actingAs(courseResumeUser())
        ->get(route('admin.courses.resume', $course))
        ->assertRedirect(route('admin.courses.wizard.deploy', $course));
});

it('routes deployed and later courses to course detail', function (CourseState $state) {
    $course = courseResumeCourse($state);

    $this->actingAs(courseResumeUser())
        ->get(route('admin.courses.resume', $course))
        ->assertRedirect(route('admin.courses.show', $course));
})->with([
    'deployed to faculty' => CourseState::DEPLOYED_TO_FACULTY,
    'faculty students invited' => CourseState::FACULTY_STUDENTS_INVITED,
    'active' => CourseState::ACTIVE,
]);

it('allows super admins to resume courses', function () {
    $course = courseResumeCourse(CourseState::CREATED);

    $this->actingAs(courseResumeUser(RoleName::SUPER_ADMIN))
        ->get(route('admin.courses.resume', $course))
        ->assertRedirect(route('admin.courses.wizard.quarters', $course));
});

it('shows continue for in-progress courses and view for deployed courses on the course list', function () {
    $inProgress = Course::factory()->create([
        'name' => 'In Progress Resume Course',
        'state' => CourseState::DEMAND_GENERATED,
    ]);
    $deployed = Course::factory()->create([
        'name' => 'Deployed Resume Course',
        'state' => CourseState::DEPLOYED_TO_FACULTY,
    ]);

    $this->actingAs(courseResumeUser());

    Livewire::test(CourseIndex::class)
        ->assertSee('In Progress Resume Course')
        ->assertSee('Deployed Resume Course')
        ->assertSee(route('admin.courses.resume', $inProgress), false)
        ->assertSee(route('admin.courses.resume', $deployed), false)
        ->assertSee('Continue')
        ->assertSee('View');
});

it('denies faculty and students from resuming courses', function (RoleName $role) {
    $course = courseResumeCourse(CourseState::CREATED);

    $this->actingAs(courseResumeUser($role))
        ->get(route('admin.courses.resume', $course))
        ->assertForbidden();
})->with([
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);

it('denies authenticated users without admin permissions from resuming courses', function () {
    $course = courseResumeCourse(CourseState::CREATED);

    $this->actingAs(courseResumeUser(null))
        ->get(route('admin.courses.resume', $course))
        ->assertForbidden();
});

it('does not create workflow side effects when resuming', function () {
    $course = courseResumeCourse(CourseState::CREATED);

    $this->actingAs(courseResumeUser())
        ->get(route('admin.courses.resume', $course))
        ->assertRedirect(route('admin.courses.wizard.quarters', $course));

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and($course->refresh()->state)->toBe(CourseState::CREATED);
});
