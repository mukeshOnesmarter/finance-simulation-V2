<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Events\CourseDeployedToFacultyBroadcast;
use App\Livewire\Admin\Courses\Wizard\BasicInfoStep;
use App\Livewire\Admin\Courses\Wizard\DecisionEnablementStep;
use App\Livewire\Admin\Courses\Wizard\DeployStep;
use App\Livewire\Admin\Courses\Wizard\FacultySelectionStep;
use App\Livewire\Admin\Courses\Wizard\IndustryConfigurationStep;
use App\Livewire\Admin\Courses\Wizard\QuarterScheduleStep;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Firm;
use App\Models\Institution;
use App\Models\Scenario;
use App\Models\User;
use App\Notifications\CourseDeployedToFaculty;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function wizardEndToEndUser(RoleName $role = RoleName::ADMIN, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

function wizardEndToEndScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

it('runs the full six step admin course creation wizard end to end', function () {
    Notification::fake();
    Event::fake([CourseDeployedToFacultyBroadcast::class]);

    $admin = wizardEndToEndUser(RoleName::ADMIN);
    $primaryFaculty = wizardEndToEndUser(RoleName::FACULTY, [
        'name' => 'End Primary Faculty',
        'email' => 'end.primary@example.com',
    ]);
    $coFaculty = wizardEndToEndUser(RoleName::FACULTY, [
        'name' => 'End Co Faculty',
        'email' => 'end.co@example.com',
    ]);
    $institution = Institution::factory()->create(['name' => 'End to End University']);
    $scenario = wizardEndToEndScenario();

    $this->actingAs($admin);

    Livewire::test(BasicInfoStep::class)
        ->set('name', 'Full Wizard Course')
        ->set('institution_id', $institution->id)
        ->set('scenario_id', $scenario->id)
        ->set('start_date', '2026-09-01')
        ->set('end_date', '2026-09-28')
        ->set('num_quarters', 2)
        ->set('num_firms', 3)
        ->set('days_per_quarter', 14)
        ->set('max_students', 60)
        ->set('license_fee_per_student_usd', '49.00')
        ->set('total_invoice_usd', '2940.00')
        ->set('payment_mode', 'invoice')
        ->set('payment_status', 'pending')
        ->set('ai_analysis_enabled', true)
        ->call('save')
        ->assertHasNoErrors();

    $course = Course::query()->where('name', 'Full Wizard Course')->firstOrFail();

    expect($course->state)->toBe(CourseState::CREATED)
        ->and($course->created_by_admin_user_id)->toBe($admin->id)
        ->and($course->session_code)->not->toBeEmpty()
        ->and($course->join_code)->not->toBeEmpty();

    Livewire::test(QuarterScheduleStep::class, ['course' => $course])
        ->set('quarters', [
            [
                'quarter_number' => 1,
                'start_date' => '2026-09-01',
                'end_date' => '2026-09-14',
                'decision_deadline_at' => '2026-09-14T17:00',
                'certification_deadline_at' => '2026-09-14T23:59',
            ],
            [
                'quarter_number' => 2,
                'start_date' => '2026-09-15',
                'end_date' => '2026-09-28',
                'decision_deadline_at' => '2026-09-28T17:00',
                'certification_deadline_at' => '2026-09-28T23:59',
            ],
        ])
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.decisions', $course));

    expect($course->refresh()->state)->toBe(CourseState::QUARTERS_CONFIGURED)
        ->and(CourseQuarter::query()->where('course_id', $course->id)->count())->toBe(2)
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(0);

    Livewire::test(DecisionEnablementStep::class, ['course' => $course])
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.industry', $course));

    expect($course->refresh()->state)->toBe(CourseState::DECISIONS_CONFIGURED)
        ->and(CourseQuarterDecisionEnabled::query()->where('course_id', $course->id)->count())->toBe(18)
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(0);

    Livewire::test(IndustryConfigurationStep::class, ['course' => $course])
        ->set('gdp_growth', 6.25)
        ->set('gdp_drift', 0.8)
        ->set('demand_profile', 'boom_bust_recovery')
        ->call('requestPrehistory')
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.faculty', $course));

    $course->refresh();

    expect($course->state)->toBe(CourseState::DEMAND_GENERATED)
        ->and($course->industry_config['gdp_growth'])->toBe(6.25)
        ->and($course->industry_config['gdp_drift'])->toBe(0.8)
        ->and($course->industry_config['demand_profile'])->toBe('boom_bust_recovery')
        ->and($course->industry_config['prehistory']['requested'])->toBeTrue()
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(0);

    Notification::assertNothingSent();
    Event::assertNotDispatched(CourseDeployedToFacultyBroadcast::class);

    Livewire::test(FacultySelectionStep::class, ['course' => $course])
        ->set('primary_faculty_user_id', $primaryFaculty->id)
        ->set('co_faculty_user_ids', [$coFaculty->id])
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.deploy', $course));

    expect($course->refresh()->state)->toBe(CourseState::FACULTY_ASSIGNED)
        ->and($course->primary_faculty_user_id)->toBe($primaryFaculty->id)
        ->and(CourseFaculty::query()->where('course_id', $course->id)->count())->toBe(2)
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(0);

    Notification::assertNothingSent();
    Event::assertNotDispatched(CourseDeployedToFacultyBroadcast::class);

    Livewire::test(DeployStep::class, ['course' => $course])
        ->call('deploy')
        ->assertRedirect(route('admin.courses.show', $course));

    $course->refresh();
    $firms = Firm::query()->where('course_id', $course->id)->orderBy('firm_number')->get();

    expect($course->state)->toBe(CourseState::DEPLOYED_TO_FACULTY)
        ->and($course->deployed_to_faculty_at)->not->toBeNull()
        ->and($firms)->toHaveCount(3)
        ->and($firms->pluck('firm_number')->all())->toBe([1, 2, 3])
        ->and($firms->pluck('name')->all())->toBe(['Firm 1', 'Firm 2', 'Firm 3'])
        ->and($firms->every(fn (Firm $firm): bool => is_int($firm->engine_seed) && $firm->engine_seed > 0))->toBeTrue();

    Notification::assertSentTo($primaryFaculty, CourseDeployedToFaculty::class);
    Notification::assertSentTo($coFaculty, CourseDeployedToFaculty::class);
    Event::assertDispatched(CourseDeployedToFacultyBroadcast::class, 2);

    $transitions = Activity::query()
        ->where('subject_type', Course::class)
        ->where('subject_id', $course->id)
        ->where('log_name', 'course_state')
        ->get()
        ->map(fn (Activity $activity): array => [
            $activity->properties->get('old_state'),
            $activity->properties->get('new_state'),
        ])
        ->all();

    expect($transitions)->toContain(
        [CourseState::CREATED->value, CourseState::QUARTERS_CONFIGURED->value],
        [CourseState::QUARTERS_CONFIGURED->value, CourseState::DECISIONS_CONFIGURED->value],
        [CourseState::DECISIONS_CONFIGURED->value, CourseState::DEMAND_GENERATED->value],
        [CourseState::DEMAND_GENERATED->value, CourseState::FACULTY_ASSIGNED->value],
        [CourseState::FACULTY_ASSIGNED->value, CourseState::DEPLOYED_TO_FACULTY->value],
    );
});
