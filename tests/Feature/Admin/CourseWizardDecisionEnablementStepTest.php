<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Admin\Courses\Wizard\DecisionEnablementStep;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function decisionEnablementUser(RoleName $role = RoleName::ADMIN): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function decisionEnablementScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function decisionEnablementCourse(array $attributes = [], int $quarters = 4): Course
{
    $scenario = decisionEnablementScenario();

    $course = Course::factory()->create(array_merge([
        'scenario_id' => $scenario->id,
        'state' => CourseState::QUARTERS_CONFIGURED,
        'num_quarters' => $quarters,
        'num_firms' => 4,
        'industry_config' => [],
    ], $attributes));

    for ($quarterNumber = 1; $quarterNumber <= $quarters; $quarterNumber++) {
        CourseQuarter::factory()->for($course)->create([
            'quarter_number' => $quarterNumber,
            'start_date' => now()->addDays($quarterNumber * 7)->toDateString(),
            'end_date' => now()->addDays(($quarterNumber * 7) + 6)->toDateString(),
        ]);
    }

    return $course;
}

function decisionCategoryId(string $code): int
{
    return ScenarioDecisionCategory::query()
        ->where('scenario_id', decisionEnablementScenario()->id)
        ->where('code', $code)
        ->valueOrFail('id');
}

it('allows admins to access step three for quarters configured courses', function () {
    $course = decisionEnablementCourse();

    $this->actingAs(decisionEnablementUser())
        ->get(route('admin.courses.wizard.decisions', $course))
        ->assertOk()
        ->assertSee('Decisions')
        ->assertSee('Decision enablement matrix')
        ->assertSee($course->name);
});

it('denies faculty and students from step three', function (RoleName $role) {
    $course = decisionEnablementCourse();

    $this->actingAs(decisionEnablementUser($role))
        ->get(route('admin.courses.wizard.decisions', $course))
        ->assertForbidden();
})->with([
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);

it('renders seeded CF Manufacturing categories and quarters in order', function () {
    $course = decisionEnablementCourse();

    $this->actingAs(decisionEnablementUser())
        ->get(route('admin.courses.wizard.decisions', $course))
        ->assertOk()
        ->assertSeeInOrder([
            'Forecasting',
            'Sourcing',
            'Pricing',
            'Production',
            'Marketing',
            'Quality',
            'Logistics',
            'Notes Elections',
            'Certification',
        ])
        ->assertSeeInOrder(['Q1', 'Q2', 'Q3', 'Q4']);
});

it('hides the save action when scenario decision categories are missing', function () {
    $scenario = Scenario::factory()->create(['code' => 'EMPTY_DECISIONS']);
    $course = Course::factory()->create([
        'scenario_id' => $scenario->id,
        'state' => CourseState::QUARTERS_CONFIGURED,
        'num_quarters' => 1,
    ]);
    CourseQuarter::factory()->for($course)->quarterNumber(1)->create();

    $this->actingAs(decisionEnablementUser())
        ->get(route('admin.courses.wizard.decisions', $course))
        ->assertOk()
        ->assertSee('Configure course quarters and scenario decision categories before saving this step.')
        ->assertDontSee('Save and continue');
});

it('hides the save action when quarters are missing', function () {
    $course = decisionEnablementCourse(quarters: 0);

    $this->actingAs(decisionEnablementUser())
        ->get(route('admin.courses.wizard.decisions', $course))
        ->assertOk()
        ->assertSee('Configure course quarters and scenario decision categories before saving this step.')
        ->assertDontSee('Save and continue');
});

it('shows the save action when quarters and categories are populated', function () {
    $course = decisionEnablementCourse();

    $this->actingAs(decisionEnablementUser())
        ->get(route('admin.courses.wizard.decisions', $course))
        ->assertOk()
        ->assertSee('Save and continue');
});

it('initializes the locked progressive unlock pattern by default', function () {
    $course = decisionEnablementCourse();

    $forecasting = decisionCategoryId('forecasting');
    $pricing = decisionCategoryId('pricing');
    $sourcing = decisionCategoryId('sourcing');
    $production = decisionCategoryId('production');
    $marketing = decisionCategoryId('marketing');
    $quality = decisionCategoryId('quality');
    $logistics = decisionCategoryId('logistics');
    $notes = decisionCategoryId('notes_elections');
    $certification = decisionCategoryId('certification');

    $this->actingAs(decisionEnablementUser());

    Livewire::test(DecisionEnablementStep::class, ['course' => $course])
        ->assertSet("matrix.1.{$forecasting}.enabled", true)
        ->assertSet("matrix.1.{$pricing}.enabled", true)
        ->assertSet("matrix.1.{$sourcing}.enabled", false)
        ->assertSet("matrix.1.{$certification}.enabled", false)
        ->assertSet("matrix.2.{$forecasting}.enabled", true)
        ->assertSet("matrix.2.{$pricing}.enabled", true)
        ->assertSet("matrix.2.{$sourcing}.enabled", true)
        ->assertSet("matrix.2.{$production}.enabled", true)
        ->assertSet("matrix.2.{$marketing}.enabled", false)
        ->assertSet("matrix.2.{$certification}.enabled", false)
        ->assertSet("matrix.3.{$marketing}.enabled", true)
        ->assertSet("matrix.3.{$quality}.enabled", true)
        ->assertSet("matrix.3.{$logistics}.enabled", true)
        ->assertSet("matrix.3.{$notes}.enabled", false)
        ->assertSet("matrix.3.{$certification}.enabled", false)
        ->assertSet("matrix.4.{$notes}.enabled", true)
        ->assertSet("matrix.4.{$certification}.enabled", false);
});

it('saves enabled and read only toggles for every quarter category combination', function () {
    $admin = decisionEnablementUser();
    $course = decisionEnablementCourse();
    $sourcing = decisionCategoryId('sourcing');
    $pricing = decisionCategoryId('pricing');

    $this->actingAs($admin);

    Livewire::test(DecisionEnablementStep::class, ['course' => $course])
        ->set("matrix.1.{$sourcing}.enabled", true)
        ->set("matrix.1.{$sourcing}.read_only", true)
        ->set("matrix.2.{$pricing}.enabled", false)
        ->set("matrix.2.{$pricing}.read_only", true)
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.industry', $course));

    expect(CourseQuarterDecisionEnabled::query()->where('course_id', $course->id)->count())->toBe(
        $course->quarters()->count() * $course->scenario->decisionCategories()->count()
    );

    $q1Sourcing = CourseQuarterDecisionEnabled::query()
        ->where('course_id', $course->id)
        ->where('quarter_number', 1)
        ->where('scenario_decision_category_id', $sourcing)
        ->firstOrFail();
    $q2Pricing = CourseQuarterDecisionEnabled::query()
        ->where('course_id', $course->id)
        ->where('quarter_number', 2)
        ->where('scenario_decision_category_id', $pricing)
        ->firstOrFail();

    expect($q1Sourcing->enabled)->toBeTrue()
        ->and($q1Sourcing->read_only)->toBeTrue()
        ->and($q2Pricing->enabled)->toBeFalse()
        ->and($q2Pricing->read_only)->toBeTrue()
        ->and($course->refresh()->state)->toBe(CourseState::DECISIONS_CONFIGURED);

    $activity = Activity::query()->where('log_name', 'course_state')->latest('id')->firstOrFail();

    expect($activity->subject_id)->toBe($course->id)
        ->and($activity->causer_id)->toBe($admin->id)
        ->and($activity->properties->get('old_state'))->toBe(CourseState::QUARTERS_CONFIGURED->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseState::DECISIONS_CONFIGURED->value)
        ->and($activity->properties->get('reason'))->toBe('Decision enablement configured');
});

it('loads saved matrix values and updates existing rows without duplicating', function () {
    $course = decisionEnablementCourse([
        'state' => CourseState::DECISIONS_CONFIGURED,
    ]);
    $forecasting = decisionCategoryId('forecasting');
    $pricing = decisionCategoryId('pricing');

    CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $forecasting,
        'enabled' => false,
        'read_only' => true,
    ]);
    CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $pricing,
        'enabled' => true,
        'read_only' => false,
    ]);

    $this->actingAs(decisionEnablementUser());

    Livewire::test(DecisionEnablementStep::class, ['course' => $course])
        ->assertSet("matrix.1.{$forecasting}.enabled", false)
        ->assertSet("matrix.1.{$forecasting}.read_only", true)
        ->set("matrix.1.{$forecasting}.enabled", true)
        ->set("matrix.1.{$forecasting}.read_only", false)
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.industry', $course));

    expect(CourseQuarterDecisionEnabled::query()->where('course_id', $course->id)->count())->toBe(
        $course->quarters()->count() * $course->scenario->decisionCategories()->count()
    )
        ->and($course->refresh()->state)->toBe(CourseState::DECISIONS_CONFIGURED)
        ->and(Activity::query()->where('subject_id', $course->id)->where('log_name', 'course_state')->count())->toBe(0);

    $updated = CourseQuarterDecisionEnabled::query()
        ->where('course_id', $course->id)
        ->where('quarter_number', 1)
        ->where('scenario_decision_category_id', $forecasting)
        ->firstOrFail();

    expect($updated->enabled)->toBeTrue()
        ->and($updated->read_only)->toBeFalse();
});

it('creates no later wizard side effects', function () {
    $course = decisionEnablementCourse([
        'industry_config' => ['gdp_growth' => 5.0],
    ]);

    $this->actingAs(decisionEnablementUser());

    Livewire::test(DecisionEnablementStep::class, ['course' => $course])
        ->call('save');

    expect($course->refresh()->industry_config)->toEqual(['gdp_growth' => 5.0])
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(CourseFaculty::query()->where('course_id', $course->id)->count())->toBe(0);
});


