<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Events\CourseDeployedToFacultyBroadcast;
use App\Livewire\Admin\Courses\Wizard\DeployStep;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Firm;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use App\Notifications\CourseDeployedToFaculty;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function deployStepUser(RoleName $role = RoleName::ADMIN, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

function deployStepScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function deployStepCourse(array $attributes = []): Course
{
    $primary = $attributes['primary_faculty_user_id'] ?? deployStepUser(RoleName::FACULTY, [
        'name' => 'Primary Faculty',
        'email' => 'primary.faculty@example.com',
    ])->id;

    $course = Course::factory()->create(array_merge([
        'scenario_id' => deployStepScenario()->id,
        'name' => 'Deployable Finance Lab',
        'state' => CourseState::FACULTY_ASSIGNED,
        'primary_faculty_user_id' => $primary,
        'num_quarters' => 2,
        'num_firms' => 3,
        'session_code' => '87654321',
        'join_code' => 'DeployJoin12',
        'industry_config' => [
            'gdp_growth' => 5.5,
            'gdp_drift' => 0.75,
            'demand_profile' => 'stable_growth',
        ],
    ], $attributes));

    for ($quarterNumber = 1; $quarterNumber <= 2; $quarterNumber++) {
        CourseQuarter::factory()->for($course)->create([
            'quarter_number' => $quarterNumber,
            'start_date' => "2026-09-0{$quarterNumber}",
            'end_date' => "2026-09-1{$quarterNumber}",
            'decision_deadline_at' => "2026-09-1{$quarterNumber} 17:00:00",
            'certification_deadline_at' => "2026-09-1{$quarterNumber} 20:00:00",
        ]);
    }

    ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->orderBy('sort_order')
        ->take(2)
        ->get()
        ->each(function (ScenarioDecisionCategory $category) use ($course): void {
            foreach ([1, 2] as $quarterNumber) {
                CourseQuarterDecisionEnabled::query()->create([
                    'course_id' => $course->id,
                    'quarter_number' => $quarterNumber,
                    'scenario_decision_category_id' => $category->id,
                    'enabled' => true,
                    'read_only' => $quarterNumber === 2,
                ]);
            }
        });

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $primary,
        'role' => 'primary',
        'added_by_admin_id' => deployStepUser(RoleName::ADMIN)->id,
        'added_at' => now(),
    ]);

    return $course;
}

function addDeployStepCoFaculty(Course $course, array $attributes = []): User
{
    $faculty = deployStepUser(RoleName::FACULTY, array_merge([
        'name' => 'Co Faculty',
        'email' => 'co.faculty@example.com',
    ], $attributes));

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'co',
        'added_by_admin_id' => deployStepUser(RoleName::ADMIN)->id,
        'added_at' => now(),
    ]);

    return $faculty;
}

it('allows admins to access step six for faculty assigned courses', function () {
    $course = deployStepCourse();

    $this->actingAs(deployStepUser(RoleName::ADMIN))
        ->get(route('admin.courses.wizard.deploy', $course))
        ->assertOk()
        ->assertSee('Deploy')
        ->assertSee('Review and deploy to faculty')
        ->assertSee(CourseState::FACULTY_ASSIGNED->value);
});

it('denies faculty and students from step six', function (RoleName $role) {
    $course = deployStepCourse();

    $this->actingAs(deployStepUser($role))
        ->get(route('admin.courses.wizard.deploy', $course))
        ->assertForbidden();
})->with([
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);

it('renders the final review summary', function () {
    $course = deployStepCourse();
    addDeployStepCoFaculty($course, ['name' => 'Second Faculty', 'email' => 'second.faculty@example.com']);

    $this->actingAs(deployStepUser(RoleName::ADMIN))
        ->get(route('admin.courses.wizard.deploy', $course))
        ->assertOk()
        ->assertSee('Deployable Finance Lab')
        ->assertSee($course->institution->name)
        ->assertSee('CF Manufacturing')
        ->assertSee('87654321')
        ->assertSee('DeployJoin12')
        ->assertSee('Q1')
        ->assertSee('Q2')
        ->assertSee('Decision enablement summary')
        ->assertSee('2 enabled')
        ->assertSee('stable_growth')
        ->assertSee('Primary Faculty')
        ->assertSee('Second Faculty')
        ->assertSee('Expected firms to create')
        ->assertSee('Firm 1 through Firm 3');
});

it('deploys a faculty assigned course by creating firms notifying faculty broadcasting and advancing state', function () {
    Notification::fake();
    Event::fake();

    $admin = deployStepUser(RoleName::ADMIN);
    $course = deployStepCourse();
    $primary = $course->primaryFaculty;
    $coFaculty = addDeployStepCoFaculty($course);

    $this->actingAs($admin);

    Livewire::test(DeployStep::class, ['course' => $course])
        ->call('deploy')
        ->assertRedirect(route('admin.courses.show', $course));

    $course->refresh();
    $firms = Firm::query()->where('course_id', $course->id)->orderBy('firm_number')->get();

    expect($firms)->toHaveCount(3)
        ->and($firms->pluck('firm_number')->all())->toBe([1, 2, 3])
        ->and($firms->pluck('name')->all())->toBe(['Firm 1', 'Firm 2', 'Firm 3'])
        ->and($firms->every(fn (Firm $firm): bool => is_int($firm->engine_seed) && $firm->engine_seed > 0))->toBeTrue()
        ->and($course->state)->toBe(CourseState::DEPLOYED_TO_FACULTY)
        ->and($course->deployed_to_faculty_at)->not->toBeNull();

    $activity = Activity::query()->where('log_name', 'course_state')->latest('id')->firstOrFail();

    expect($activity->subject_id)->toBe($course->id)
        ->and($activity->causer_id)->toBe($admin->id)
        ->and($activity->properties->get('old_state'))->toBe(CourseState::FACULTY_ASSIGNED->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseState::DEPLOYED_TO_FACULTY->value)
        ->and($activity->properties->get('reason'))->toBe('Course deployed to faculty');

    Notification::assertSentTo($primary, CourseDeployedToFaculty::class);
    Notification::assertSentTo($coFaculty, CourseDeployedToFaculty::class);

    Event::assertDispatched(CourseDeployedToFacultyBroadcast::class, 2);
    Event::assertDispatched(
        CourseDeployedToFacultyBroadcast::class,
        fn (CourseDeployedToFacultyBroadcast $event): bool => $event->course->is($course) && $event->facultyUser->is($primary)
    );
    Event::assertDispatched(
        CourseDeployedToFacultyBroadcast::class,
        fn (CourseDeployedToFacultyBroadcast $event): bool => $event->course->is($course) && $event->facultyUser->is($coFaculty)
    );
});

it('does not create or modify firms when any firm already exists', function () {
    Notification::fake();
    Event::fake();

    $course = deployStepCourse(['num_firms' => 4]);
    $existingFirmId = (string) \Illuminate\Support\Str::uuid();
    $existingFirm = Firm::query()->create([
        'id' => $existingFirmId,
        'course_id' => $course->id,
        'firm_number' => 99,
        'name' => 'Existing Firm',
        'engine_seed' => Firm::calculateEngineSeed($course->id, $existingFirmId),
    ]);

    $this->actingAs(deployStepUser(RoleName::ADMIN));

    Livewire::test(DeployStep::class, ['course' => $course])
        ->call('deploy')
        ->assertRedirect(route('admin.courses.show', $course));

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(1)
        ->and($existingFirm->refresh()->firm_number)->toBe(99)
        ->and($existingFirm->name)->toBe('Existing Firm');
});

it('is idempotent after deployment and does not duplicate firms notifications or events', function () {
    Notification::fake();
    Event::fake();

    $course = deployStepCourse();
    addDeployStepCoFaculty($course);

    $this->actingAs(deployStepUser(RoleName::ADMIN));

    Livewire::test(DeployStep::class, ['course' => $course])->call('deploy');

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(3);

    Notification::fake();
    Event::fake();

    $this->get(route('admin.courses.wizard.deploy', $course->refresh()))
        ->assertRedirect(route('admin.courses.show', $course));

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(3)
        ->and(Activity::query()->where('subject_id', $course->id)->where('log_name', 'course_state')->count())->toBe(1);

    Notification::assertNothingSent();
    Event::assertNotDispatched(CourseDeployedToFacultyBroadcast::class);
});

it('does not permit deployment before faculty assigned', function () {
    Notification::fake();
    Event::fake();

    $course = deployStepCourse(['state' => CourseState::DEMAND_GENERATED]);

    $this->actingAs(deployStepUser(RoleName::ADMIN))
        ->get(route('admin.courses.wizard.deploy', $course))
        ->assertRedirect(route('admin.courses.wizard.faculty', $course));

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and($course->refresh()->state)->toBe(CourseState::DEMAND_GENERATED);

    Notification::assertNothingSent();
    Event::assertNotDispatched(CourseDeployedToFacultyBroadcast::class);
});

it('redirects to course detail after deployment', function () {
    expect(Route::has('admin.courses.show'))->toBeTrue();

    Notification::fake();
    Event::fake();

    $course = deployStepCourse();

    $this->actingAs(deployStepUser(RoleName::ADMIN));

    Livewire::test(DeployStep::class, ['course' => $course])
        ->call('deploy')
        ->assertRedirect(route('admin.courses.show', $course));
});

it('creates no engine records student invitations or certification records', function () {
    Notification::fake();
    Event::fake();

    $course = deployStepCourse();

    $this->actingAs(deployStepUser(RoleName::ADMIN));

    Livewire::test(DeployStep::class, ['course' => $course])
        ->call('deploy');

    expect(\Illuminate\Support\Facades\DB::table('engine_results')->count())->toBe(0)
        ->and(Schema::hasTable('certifications'))->toBeFalse()
        ->and(Invitation::query()->where('course_id', $course->id)->count())->toBe(0);
});



