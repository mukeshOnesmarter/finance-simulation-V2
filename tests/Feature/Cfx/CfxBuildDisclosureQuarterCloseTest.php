<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxScenarioConfigService;
use App\Services\Cfx\CfxTransitionService;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Collection;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            return [];
        }

        public function persistEngineResults(CourseQuarter $quarter, array $results, ?User $generatedBy = null): Collection
        {
            return collect();
        }
    });
});

function cfxDisclosureCloseService(): CfxTransitionService
{
    return app(CfxTransitionService::class);
}

function cfxDisclosureFaculty(): User
{
    $faculty = User::factory()->create();
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxDisclosureScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxDisclosureCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', 'MANUFACTURING')
        ->firstOrFail();
}

function cfxDisclosureCourse(Scenario $scenario): Course
{
    return Course::factory()->forScenario($scenario)->create([
        'name' => 'CFX Disclosure Close Test',
        'state' => CourseState::ACTIVE,
    ]);
}

function cfxDisclosureAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxDisclosureOpenQuarter(Course $course, int $quarterNumber): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::OPEN,
        'opened_at' => now(),
    ]);
}

function cfxDisclosureReadyFirm(CourseQuarter $quarter): Firm
{
    $firm = Firm::factory()->for($quarter->course)->create();

    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->submitted()
        ->create(['category' => 'forecasting']);

    return $firm;
}

function cfxDisclosureCloseQuarter(Course $course, User $faculty): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('closeCurrentQuarter');
}

it('does not trigger build disclosure when closing a non CFX course quarter', function () {
    $faculty = cfxDisclosureFaculty();
    $course = cfxDisclosureCourse(cfxDisclosureCfScenario());
    cfxDisclosureAssignFaculty($course, $faculty);
    cfxDisclosureOpenQuarter($course, 6);

    cfxDisclosureCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect(cfxDisclosureCloseService()->hasBuildDisclosureOccurred($course->refresh()))->toBeFalse();
});

it('does not trigger build disclosure when closing a CFX build quarter before the final build quarter', function () {
    $faculty = cfxDisclosureFaculty();
    $course = cfxDisclosureCourse(cfxDisclosureScenario());
    cfxDisclosureAssignFaculty($course, $faculty);
    cfxDisclosureOpenQuarter($course, 5);

    cfxDisclosureCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect(cfxDisclosureCloseService()->hasBuildDisclosureOccurred($course->refresh()))->toBeFalse();
});

it('triggers build disclosure when closing the final CFX build quarter', function () {
    $faculty = cfxDisclosureFaculty();
    $course = cfxDisclosureCourse(cfxDisclosureScenario());
    cfxDisclosureAssignFaculty($course, $faculty);
    $quarter = cfxDisclosureOpenQuarter($course, 6);
    cfxDisclosureReadyFirm($quarter);

    cfxDisclosureCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect(cfxDisclosureCloseService()->hasBuildDisclosureOccurred($course->refresh()))->toBeTrue()
        ->and(data_get($course->industry_config, 'cfx_state.build_disclosure_triggered_by_user_id'))->toBe($faculty->id);
});

it('records a disclosure timestamp after final build quarter close', function () {
    $faculty = cfxDisclosureFaculty();
    $course = cfxDisclosureCourse(cfxDisclosureScenario());
    cfxDisclosureAssignFaculty($course, $faculty);
    $quarter = cfxDisclosureOpenQuarter($course, 6);
    cfxDisclosureReadyFirm($quarter);

    cfxDisclosureCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect(cfxDisclosureCloseService()->getBuildDisclosureTimestamp($course->refresh()))->not->toBeNull();
});

it('keeps disclosure idempotent if close is called again after disclosure', function () {
    $faculty = cfxDisclosureFaculty();
    $course = cfxDisclosureCourse(cfxDisclosureScenario());
    cfxDisclosureAssignFaculty($course, $faculty);
    $quarter = cfxDisclosureOpenQuarter($course, 6);
    cfxDisclosureReadyFirm($quarter);

    cfxDisclosureCloseQuarter($course, $faculty)->assertHasNoErrors();
    $timestamp = cfxDisclosureCloseService()->getBuildDisclosureTimestamp($course->refresh())?->toISOString();

    $this->travel(5)->minutes();

    cfxDisclosureCloseQuarter($course->refresh(), $faculty)->assertHasErrors(['quarter']);

    expect(cfxDisclosureCloseService()->getBuildDisclosureTimestamp($course->refresh())?->toISOString())->toBe($timestamp);
});

it('does not trigger build disclosure when an active firm has not submitted or closed the final build quarter', function () {
    $faculty = cfxDisclosureFaculty();
    $course = cfxDisclosureCourse(cfxDisclosureScenario());
    cfxDisclosureAssignFaculty($course, $faculty);
    $quarter = cfxDisclosureOpenQuarter($course, 6);
    cfxDisclosureReadyFirm($quarter);
    Firm::factory()->for($course)->create(['firm_number' => 2]);

    cfxDisclosureCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect(cfxDisclosureCloseService()->hasBuildDisclosureOccurred($course->refresh()))->toBeFalse();
});

it('does not retrigger disclosure when closing an adversarial quarter', function () {
    $faculty = cfxDisclosureFaculty();
    $course = cfxDisclosureCourse(cfxDisclosureScenario());
    cfxDisclosureAssignFaculty($course, $faculty);
    cfxDisclosureCloseService()->triggerBuildDisclosure($course, $faculty);
    $timestamp = cfxDisclosureCloseService()->getBuildDisclosureTimestamp($course->refresh())?->toISOString();
    cfxDisclosureOpenQuarter($course, 7);

    $this->travel(5)->minutes();

    cfxDisclosureCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect(cfxDisclosureCloseService()->getBuildDisclosureTimestamp($course->refresh())?->toISOString())->toBe($timestamp);
});

it('uses custom phase config four four two to trigger on quarter four and not quarter six', function () {
    $scenario = cfxDisclosureScenario();
    app(CfxScenarioConfigService::class)->persistForScenario($scenario, [
        'product_variant' => 'cfx',
        'build_phase_quarters' => 4,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 2,
    ]);

    $faculty = cfxDisclosureFaculty();
    $triggerCourse = cfxDisclosureCourse($scenario);
    cfxDisclosureAssignFaculty($triggerCourse, $faculty);
    $triggerQuarter = cfxDisclosureOpenQuarter($triggerCourse, 4);
    cfxDisclosureReadyFirm($triggerQuarter);

    cfxDisclosureCloseQuarter($triggerCourse, $faculty)->assertHasNoErrors();

    $nonTriggerCourse = cfxDisclosureCourse($scenario);
    cfxDisclosureAssignFaculty($nonTriggerCourse, $faculty);
    cfxDisclosureOpenQuarter($nonTriggerCourse, 6);

    cfxDisclosureCloseQuarter($nonTriggerCourse, $faculty)->assertHasNoErrors();

    expect(cfxDisclosureCloseService()->hasBuildDisclosureOccurred($triggerCourse->refresh()))->toBeTrue()
        ->and(cfxDisclosureCloseService()->hasBuildDisclosureOccurred($nonTriggerCourse->refresh()))->toBeFalse();
});

it('does not trigger disclosure when close fails and the quarter remains open', function () {
    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine failure before close');
        }
    });

    $faculty = cfxDisclosureFaculty();
    $course = cfxDisclosureCourse(cfxDisclosureScenario());
    cfxDisclosureAssignFaculty($course, $faculty);
    $quarter = cfxDisclosureOpenQuarter($course, 6);

    expect(fn () => cfxDisclosureCloseQuarter($course, $faculty))
        ->toThrow(RuntimeException::class, 'engine failure before close');

    expect($quarter->refresh()->state)->toBe(CourseQuarterState::OPEN)
        ->and(cfxDisclosureCloseService()->hasBuildDisclosureOccurred($course->refresh()))->toBeFalse();
});
