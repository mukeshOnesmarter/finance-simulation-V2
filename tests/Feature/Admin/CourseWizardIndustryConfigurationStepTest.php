<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Admin\Courses\Wizard\IndustryConfigurationStep;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function industryStepUser(RoleName $role = RoleName::ADMIN): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function industryStepScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function industryStepCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => industryStepScenario()->id,
        'state' => CourseState::DECISIONS_CONFIGURED,
        'industry_config' => [],
    ], $attributes));
}

it('allows admins to access step four for decisions configured courses', function () {
    $course = industryStepCourse();

    $this->actingAs(industryStepUser())
        ->get(route('admin.courses.wizard.industry', $course))
        ->assertOk()
        ->assertSee('Industry')
        ->assertSee('Industry configuration')
        ->assertSee($course->name)
        ->assertSee(CourseState::DECISIONS_CONFIGURED->value);
});

it('denies faculty and students from step four', function (RoleName $role) {
    $course = industryStepCourse();

    $this->actingAs(industryStepUser($role))
        ->get(route('admin.courses.wizard.industry', $course))
        ->assertForbidden();
})->with([
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);

it('loads defaults from scenario parameters', function () {
    $course = industryStepCourse();

    $this->actingAs(industryStepUser());

    Livewire::test(IndustryConfigurationStep::class, ['course' => $course])
        ->assertSet('gdp_growth', 5.0)
        ->assertSet('gdp_drift', 0.5)
        ->assertSet('demand_profile', 'stable_growth');
});

it('offers exactly the approved demand profile options and no custom option', function () {
    $course = industryStepCourse();

    $this->actingAs(industryStepUser());

    $component = Livewire::test(IndustryConfigurationStep::class, ['course' => $course])
        ->assertSee('Stable Growth')
        ->assertSee('Mature Market')
        ->assertSee('Boom Bust Recovery')
        ->assertSee('Recession')
        ->assertDontSee('Custom');

    expect(array_keys($component->instance()->demandProfiles()))->toBe([
        'stable_growth',
        'mature_market',
        'boom_bust_recovery',
        'recession',
    ]);
});

it('validates industry configuration input', function () {
    $course = industryStepCourse();

    $this->actingAs(industryStepUser());

    Livewire::test(IndustryConfigurationStep::class, ['course' => $course])
        ->set('gdp_growth', '')
        ->set('gdp_drift', 'not-numeric')
        ->set('demand_profile', 'custom')
        ->call('save')
        ->assertHasErrors([
            'gdp_growth' => 'required',
            'gdp_drift' => 'numeric',
            'demand_profile' => 'in',
        ]);
});

it('saves overrides advances to demand generated and logs the transition', function () {
    $admin = industryStepUser();
    $course = industryStepCourse();

    $this->actingAs($admin);

    Livewire::test(IndustryConfigurationStep::class, ['course' => $course])
        ->set('gdp_growth', 6.25)
        ->set('gdp_drift', 0.75)
        ->set('demand_profile', 'mature_market')
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.faculty', $course));

    expect($course->refresh()->industry_config)->toBe([
        'gdp_growth' => 6.25,
        'gdp_drift' => 0.75,
        'demand_profile' => 'mature_market',
    ])
        ->and($course->state)->toBe(CourseState::DEMAND_GENERATED);

    $activity = Activity::query()->where('log_name', 'course_state')->latest('id')->firstOrFail();

    expect($activity->subject_id)->toBe($course->id)
        ->and($activity->causer_id)->toBe($admin->id)
        ->and($activity->properties->get('old_state'))->toBe(CourseState::DECISIONS_CONFIGURED->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseState::DEMAND_GENERATED->value)
        ->and($activity->properties->get('reason'))->toBe('Industry configuration saved and pre-history placeholder recorded');
});

it('records the prehistory placeholder only when requested', function () {
    $admin = industryStepUser();
    $course = industryStepCourse();

    $this->actingAs($admin);

    Livewire::test(IndustryConfigurationStep::class, ['course' => $course])
        ->set('gdp_growth', 5.5)
        ->set('gdp_drift', 0.6)
        ->set('demand_profile', 'stable_growth')
        ->call('requestPrehistory')
        ->assertSet('prehistoryRequested', true)
        ->call('save');

    $prehistory = $course->refresh()->industry_config['prehistory'];

    expect($prehistory['requested'])->toBeTrue()
        ->and($prehistory['requested_by_user_id'])->toBe($admin->id)
        ->and(Carbon::parse($prehistory['requested_at'])->isPast() || Carbon::parse($prehistory['requested_at'])->isCurrentSecond())->toBeTrue();
});

it('does not mark prehistory requested when the placeholder button is not clicked', function () {
    $course = industryStepCourse();

    $this->actingAs(industryStepUser());

    Livewire::test(IndustryConfigurationStep::class, ['course' => $course])
        ->set('gdp_growth', 5.5)
        ->set('gdp_drift', 0.6)
        ->set('demand_profile', 'recession')
        ->call('save');

    expect($course->refresh()->industry_config)
        ->not->toHaveKey('prehistory');
});

it('allows editing after demand is generated without advancing further or logging another transition', function () {
    $course = industryStepCourse([
        'state' => CourseState::DEMAND_GENERATED,
        'industry_config' => [
            'gdp_growth' => 4.0,
            'gdp_drift' => 0.25,
            'demand_profile' => 'stable_growth',
        ],
    ]);

    $this->actingAs(industryStepUser());

    Livewire::test(IndustryConfigurationStep::class, ['course' => $course])
        ->assertSet('gdp_growth', 4.0)
        ->assertSet('gdp_drift', 0.25)
        ->set('demand_profile', 'boom_bust_recovery')
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.faculty', $course));

    expect($course->refresh()->state)->toBe(CourseState::DEMAND_GENERATED)
        ->and($course->industry_config['demand_profile'])->toBe('boom_bust_recovery')
        ->and(Activity::query()->where('subject_id', $course->id)->where('log_name', 'course_state')->count())->toBe(0);
});

it('creates no engine jobs engine results firms faculty assignments notifications or deployment side effects', function () {
    Bus::fake();
    Queue::fake();
    Notification::fake();

    $course = industryStepCourse();

    $this->actingAs(industryStepUser());

    Livewire::test(IndustryConfigurationStep::class, ['course' => $course])
        ->call('requestPrehistory')
        ->call('save');

    Bus::assertNothingDispatched();
    Queue::assertNothingPushed();
    Notification::assertNothingSent();

    expect(\Illuminate\Support\Facades\DB::table('engine_results')->count())->toBe(0)
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(CourseFaculty::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and($course->refresh()->deployed_to_faculty_at)->toBeNull()
        ->and($course->deployed_to_students_at)->toBeNull();
});
