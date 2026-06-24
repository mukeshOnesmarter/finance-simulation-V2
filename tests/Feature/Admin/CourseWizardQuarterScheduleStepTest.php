<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Admin\Courses\Wizard\QuarterScheduleStep;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Firm;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
});

function quarterScheduleUser(RoleName $role = RoleName::ADMIN): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function quarterScheduleCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'state' => CourseState::CREATED,
        'num_quarters' => 3,
        'num_firms' => 4,
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-30',
        'days_per_quarter' => 10,
    ], $attributes));
}

it('allows admins to access step two for created courses', function () {
    $course = quarterScheduleCourse();

    $this->actingAs(quarterScheduleUser())
        ->get(route('admin.courses.wizard.quarters', $course))
        ->assertOk()
        ->assertSee('Quarters')
        ->assertSee('Quarter schedule')
        ->assertSee($course->name);
});

it('denies faculty and students from step two', function (RoleName $role) {
    $course = quarterScheduleCourse();

    $this->actingAs(quarterScheduleUser($role))
        ->get(route('admin.courses.wizard.quarters', $course))
        ->assertForbidden();
})->with([
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);

it('generates smart defaults from course start and end dates', function () {
    $course = quarterScheduleCourse([
        'num_quarters' => 3,
        'start_date' => '2026-01-01',
        'end_date' => '2026-01-30',
    ]);

    $this->actingAs(quarterScheduleUser());

    Livewire::test(QuarterScheduleStep::class, ['course' => $course])
        ->assertSet('quarters.0.start_date', '2026-01-01')
        ->assertSet('quarters.0.end_date', '2026-01-10')
        ->assertSet('quarters.1.start_date', '2026-01-11')
        ->assertSet('quarters.1.end_date', '2026-01-20')
        ->assertSet('quarters.2.start_date', '2026-01-21')
        ->assertSet('quarters.2.end_date', '2026-01-30');
});

it('generates smart defaults from start date and days per quarter', function () {
    $course = quarterScheduleCourse([
        'num_quarters' => 2,
        'start_date' => '2026-02-01',
        'end_date' => null,
        'days_per_quarter' => 7,
    ]);

    $this->actingAs(quarterScheduleUser());

    Livewire::test(QuarterScheduleStep::class, ['course' => $course])
        ->assertSet('quarters.0.start_date', '2026-02-01')
        ->assertSet('quarters.0.end_date', '2026-02-07')
        ->assertSet('quarters.1.start_date', '2026-02-08')
        ->assertSet('quarters.1.end_date', '2026-02-14');
});

it('validates quarter date and deadline ordering', function () {
    $course = quarterScheduleCourse(['num_quarters' => 1]);

    $this->actingAs(quarterScheduleUser());

    Livewire::test(QuarterScheduleStep::class, ['course' => $course])
        ->set('quarters.0.start_date', '2026-03-10')
        ->set('quarters.0.end_date', '2026-03-01')
        ->set('quarters.0.decision_deadline_at', '2026-03-05T17:00')
        ->set('quarters.0.certification_deadline_at', '2026-03-04T17:00')
        ->call('save')
        ->assertHasErrors([
            'quarters.0.end_date' => 'after_or_equal',
            'quarters.0.certification_deadline_at' => 'after_or_equal',
        ]);
});

it('creates exactly one pending quarter per course quarter and advances to configured', function () {
    $admin = quarterScheduleUser();
    $course = quarterScheduleCourse(['num_quarters' => 2]);

    $this->actingAs($admin);

    Livewire::test(QuarterScheduleStep::class, ['course' => $course])
        ->set('quarters.0.start_date', '2026-04-01')
        ->set('quarters.0.end_date', '2026-04-10')
        ->set('quarters.0.decision_deadline_at', '2026-04-09T17:00')
        ->set('quarters.0.certification_deadline_at', '2026-04-10T17:00')
        ->set('quarters.1.start_date', '2026-04-11')
        ->set('quarters.1.end_date', '2026-04-20')
        ->set('quarters.1.decision_deadline_at', '2026-04-19T17:00')
        ->set('quarters.1.certification_deadline_at', '2026-04-20T17:00')
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.decisions', $course));

    $quarters = $course->quarters()->orderBy('quarter_number')->get();

    expect($quarters)->toHaveCount(2)
        ->and($quarters->pluck('quarter_number')->all())->toBe([1, 2])
        ->and($quarters->every(fn (CourseQuarter $quarter): bool => $quarter->state === CourseQuarterState::LOCKED))->toBeTrue()
        ->and($course->refresh()->state)->toBe(CourseState::QUARTERS_CONFIGURED);

    $activity = Activity::query()->where('log_name', 'course_state')->latest('id')->firstOrFail();

    expect($activity->subject_id)->toBe($course->id)
        ->and($activity->causer_id)->toBe($admin->id)
        ->and($activity->properties->get('old_state'))->toBe(CourseState::CREATED->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseState::QUARTERS_CONFIGURED->value)
        ->and($activity->properties->get('reason'))->toBe('Quarter schedule configured');
});

it('updates existing quarters without duplicating and does not advance past configured', function () {
    $course = quarterScheduleCourse([
        'state' => CourseState::QUARTERS_CONFIGURED,
        'num_quarters' => 2,
    ]);

    CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'start_date' => '2026-05-01',
        'end_date' => '2026-05-05',
        'decision_deadline_at' => '2026-05-04 17:00:00',
        'certification_deadline_at' => '2026-05-05 17:00:00',
    ]);
    CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 2,
        'start_date' => '2026-05-06',
        'end_date' => '2026-05-10',
        'decision_deadline_at' => '2026-05-09 17:00:00',
        'certification_deadline_at' => '2026-05-10 17:00:00',
    ]);

    $this->actingAs(quarterScheduleUser());

    Livewire::test(QuarterScheduleStep::class, ['course' => $course])
        ->set('quarters.0.end_date', '2026-05-07')
        ->set('quarters.0.decision_deadline_at', '2026-05-06T17:00')
        ->set('quarters.0.certification_deadline_at', '2026-05-07T17:00')
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.decisions', $course));

    expect($course->quarters()->count())->toBe(2)
        ->and($course->quarters()->where('quarter_number', 1)->first()->end_date->format('Y-m-d'))->toBe('2026-05-07')
        ->and($course->refresh()->state)->toBe(CourseState::QUARTERS_CONFIGURED)
        ->and(Activity::query()->where('subject_id', $course->id)->where('log_name', 'course_state')->count())->toBe(0);
});

it('creates no later wizard side effects', function () {
    $course = quarterScheduleCourse(['num_quarters' => 1]);

    $this->actingAs(quarterScheduleUser());

    Livewire::test(QuarterScheduleStep::class, ['course' => $course])
        ->call('save');

    expect(CourseQuarterDecisionEnabled::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(CourseFaculty::query()->where('course_id', $course->id)->count())->toBe(0);
});
