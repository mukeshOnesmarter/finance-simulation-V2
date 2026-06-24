<?php

use App\Enums\ProductCode;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Events\CourseDeployedToFacultyBroadcast;
use App\Livewire\Admin\Courses\Wizard\BasicInfoStep;
use App\Livewire\Admin\Courses\Wizard\DecisionEnablementStep;
use App\Livewire\Admin\Courses\Wizard\DeployStep;
use App\Livewire\Admin\Courses\Wizard\FacultySelectionStep;
use App\Livewire\Admin\Courses\Wizard\IndustryConfigurationStep;
use App\Livewire\Admin\Courses\Wizard\QuarterScheduleStep;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\Institution;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\ScenarioParameter;
use App\Models\User;
use App\Services\Cfx\CfxPhaseService;
use App\Services\Cfx\CfxScenarioConfigService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function seededCfxScenarioConfigService(): CfxScenarioConfigService
{
    return app(CfxScenarioConfigService::class);
}

function seededCfxPhaseService(): CfxPhaseService
{
    return app(CfxPhaseService::class);
}

function seedCfxScenarioProfile(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);
    test()->seed(CfxManufacturingScenarioSeeder::class);

    $cfProduct = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $cfProduct->id)
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function seededCfScenarioProfile(): Scenario
{
    $cfProduct = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $cfProduct->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function seededCfxUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('creates or updates a seeded CFX scenario configuration profile', function () {
    $scenario = seedCfxScenarioProfile();
    test()->seed(CfxManufacturingScenarioSeeder::class);

    $configParameter = ScenarioParameter::query()
        ->where('scenario_id', $scenario->id)
        ->where('parameter_key', 'cfx_config')
        ->first();

    expect($scenario->refresh()->name)->toBe('FLEXEE CFX Manufacturing')
        ->and(Scenario::where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)->count())->toBe(1)
        ->and($configParameter)->not->toBeNull()
        ->and($configParameter->data_type)->toBe('json');
});

it('resolves the seeded CFX scenario as product variant cfx', function () {
    $scenario = seedCfxScenarioProfile();

    expect(seededCfxScenarioConfigService()->getProductVariantForScenario($scenario))
        ->toBe(CfxScenarioConfigService::PRODUCT_VARIANT_CFX);
});

it('returns the seeded six four three phase config', function () {
    $scenario = seedCfxScenarioProfile();

    expect(seededCfxScenarioConfigService()->getPhaseConfigForScenario($scenario))->toBe([
        'build_phase_quarters' => 6,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 3,
    ]);
});

it('lets CfxPhaseService consume the seeded phase config', function () {
    $phaseConfig = seededCfxScenarioConfigService()->getPhaseConfigForScenario(seedCfxScenarioProfile());
    $phaseService = seededCfxPhaseService();

    expect($phaseService->getPhaseForQuarter(1, $phaseConfig))->toBe(CfxPhaseService::PHASE_BUILD)
        ->and($phaseService->isFinalBuildQuarter(6, $phaseConfig))->toBeTrue()
        ->and($phaseService->getPhaseForQuarter(7, $phaseConfig))->toBe(CfxPhaseService::PHASE_ADVERSARIAL)
        ->and($phaseService->isFinalAdversarialQuarter(10, $phaseConfig))->toBeTrue()
        ->and($phaseService->getPhaseForQuarter(11, $phaseConfig))->toBe(CfxPhaseService::PHASE_POST_BID)
        ->and($phaseService->isFinalPostBidQuarter(13, $phaseConfig))->toBeTrue();
});

it('seeds the expected DCF configuration', function () {
    $config = seededCfxScenarioConfigService()->fromScenario(seedCfxScenarioProfile());

    expect($config)
        ->toMatchArray([
            'dcf_projection_horizon_quarters' => 20,
            'dcf_wacc_annual' => 0.10,
            'dcf_terminal_growth_rate_annual' => 0.025,
            'dcf_wacc_tied_to_credit_tier' => false,
        ]);
});

it('seeds valid adversarial postbid and overall scoring weights', function () {
    $config = seededCfxScenarioConfigService()->fromScenario(seedCfxScenarioProfile());

    expect($config['adversarial_proximity_weight'] + $config['adversarial_reasoning_weight'])->toBe(1.0)
        ->and($config['postbid_operational_weight'] + $config['postbid_capital_structure_weight'])->toBe(1.0)
        ->and($config['overall_build_weight'] + $config['overall_adversarial_weight'] + $config['overall_postbid_weight'])->toBe(1.0);
});

it('passes CFX scenario config validation for the seeded config', function () {
    $config = seededCfxScenarioConfigService()->fromScenario(seedCfxScenarioProfile());

    expect(seededCfxScenarioConfigService()->validate($config))->toBe([]);
});

it('seeds CFX Manufacturing with the full CF manufacturing decision categories and parameters', function () {
    $scenario = seedCfxScenarioProfile();

    expect($scenario->decisionCategories()->count())->toBe(9)
        ->and($scenario->decisionCategories()->orderBy('sort_order')->pluck('code')->all())->toBe([
            'forecasting',
            'sourcing',
            'pricing',
            'production',
            'marketing',
            'quality',
            'logistics',
            'notes_elections',
            'certification',
        ])
        ->and($scenario->parameters()->where('parameter_key', '!=', 'cfx_config')->count())->toBe(118)
        ->and($scenario->parameters()->where('parameter_key', 'minimum_cash_buffer')->first()?->parameter_value)->toBe(['value' => 1000000])
        ->and($scenario->parameters()->where('parameter_key', 'p1_base_price')->exists())->toBeTrue()
        ->and($scenario->parameters()->where('parameter_key', 'fixed_overhead_per_period')->exists())->toBeTrue();
});

it('supports a seeded CFX course through the wizard and Q1 close without manual database intervention', function () {
    Notification::fake();
    Event::fake([CourseDeployedToFacultyBroadcast::class]);

    test()->seed(RolePermissionSeeder::class);
    $scenario = seedCfxScenarioProfile();
    $admin = seededCfxUser(RoleName::ADMIN);
    $faculty = seededCfxUser(RoleName::FACULTY);
    $institution = Institution::factory()->create(['name' => 'Seeded CFX University']);

    test()->actingAs($admin);

    Livewire::test(BasicInfoStep::class)
        ->set('name', 'Seeded CFX Wizard Course')
        ->set('institution_id', $institution->id)
        ->set('scenario_id', $scenario->id)
        ->set('start_date', '2026-09-01')
        ->set('num_quarters', 13)
        ->set('num_firms', 2)
        ->set('days_per_quarter', 7)
        ->call('save')
        ->assertHasNoErrors();

    $course = Course::query()->where('name', 'Seeded CFX Wizard Course')->firstOrFail();

    Livewire::test(QuarterScheduleStep::class, ['course' => $course])
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.decisions', $course));

    Livewire::test(DecisionEnablementStep::class, ['course' => $course->refresh()])
        ->assertSee('Forecasting')
        ->assertSee('Certification')
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.industry', $course));

    expect(CourseQuarter::query()->where('course_id', $course->id)->count())->toBe(13)
        ->and(CourseQuarterDecisionEnabled::query()->where('course_id', $course->id)->count())->toBe(117);

    Livewire::test(IndustryConfigurationStep::class, ['course' => $course->refresh()])
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.faculty', $course));

    Livewire::test(FacultySelectionStep::class, ['course' => $course->refresh()])
        ->set('primary_faculty_user_id', $faculty->id)
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.deploy', $course));

    Livewire::test(DeployStep::class, ['course' => $course->refresh()])
        ->call('deploy')
        ->assertRedirect(route('admin.courses.show', $course));

    $course->refresh();

    expect($course->state)->toBe(CourseState::DEPLOYED_TO_FACULTY)
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(2)
        ->and(CourseFaculty::query()->where('course_id', $course->id)->where('user_id', $faculty->id)->exists())->toBeTrue();

    $course->forceFill(['state' => CourseState::DEPLOYED_TO_STUDENTS])->save();

    test()->actingAs($faculty);

    Livewire::test(QuarterManagement::class, ['course' => $course->fresh()])
        ->call('openNextQuarter')
        ->assertHasNoErrors()
        ->call('closeCurrentQuarter')
        ->assertHasNoErrors();

    expect($course->refresh()->state)->toBe(CourseState::ACTIVE)
        ->and($course->quarters()->where('quarter_number', 1)->firstOrFail()->state->value)->toBe('CLOSED')
        ->and(EngineResult::query()->whereIn('firm_id', Firm::query()->where('course_id', $course->id)->pluck('id'))->count())->toBe(2);
});

it('keeps the existing CF manufacturing scenario as product variant cf', function () {
    seedCfxScenarioProfile();

    expect(seededCfxScenarioConfigService()->getProductVariantForScenario(seededCfScenarioProfile()))
        ->toBe(CfxScenarioConfigService::PRODUCT_VARIANT_CF);
});
