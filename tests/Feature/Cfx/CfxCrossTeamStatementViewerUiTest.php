<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Student\Cfx\CrossTeamStatementViewer;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxTransitionService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxViewerUiStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxViewerUiScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxViewerUiCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxViewerUiCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxViewerUiScenario())->create([
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxViewerUiFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxViewerUiEnroll(User $student, Course $course, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
}

function cfxViewerUiQuarter(Course $course, int $quarterNumber): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'closed_at' => now(),
    ]);
}

function cfxViewerUiResult(CourseQuarter $quarter, Firm $firm, array $overrides = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_merge([
                'is_p1_rev' => 400.0,
                'is_p2_rev' => 100.0,
                'cf_net_income' => 80.0,
                'bs_cash' => 900.0,
                'n5_balance' => 300.0,
                'n5_cov_curr' => 2.25,
            ], $overrides),
        ]);
}

function cfxViewerUiComponent(User $student): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($student)->test(CrossTeamStatementViewer::class);
}

it('registers the student CFX rival statements route', function () {
    expect(route('student.cfx.rivals'))->toContain('/student/cfx/rival-statements');
});

it('shows locked unavailable state for non CFX courses', function () {
    $student = cfxViewerUiStudent();
    $course = cfxViewerUiCourse(cfxViewerUiCfScenario());
    $viewerFirm = cfxViewerUiFirm($course, 1, 'Viewer Firm');
    cfxViewerUiFirm($course, 2, 'Rival Firm');
    cfxViewerUiEnroll($student, $course, $viewerFirm);
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    cfxViewerUiComponent($student)
        ->assertSee('Rival statements are locked until the Build Phase disclosure event.')
        ->assertDontSee('Rival Firm');
});

it('shows locked message before disclosure', function () {
    $student = cfxViewerUiStudent();
    $course = cfxViewerUiCourse();
    $viewerFirm = cfxViewerUiFirm($course, 1, 'Viewer Firm');
    cfxViewerUiFirm($course, 2, 'Rival Firm');
    cfxViewerUiEnroll($student, $course, $viewerFirm);

    cfxViewerUiComponent($student)
        ->assertSee('Rival statements are locked until the Build Phase disclosure event.')
        ->assertDontSee('Rival Firm');
});

it('shows rival firm list after disclosure while excluding current and other course firms', function () {
    $student = cfxViewerUiStudent();
    $course = cfxViewerUiCourse();
    $viewerFirm = cfxViewerUiFirm($course, 1, 'Viewer Firm');
    $rivalA = cfxViewerUiFirm($course, 2, 'Rival Alpha');
    cfxViewerUiFirm($course, 3, 'Rival Beta');
    $otherCourse = cfxViewerUiCourse();
    cfxViewerUiFirm($otherCourse, 4, 'Other Course Rival');
    cfxViewerUiEnroll($student, $course, $viewerFirm);
    cfxViewerUiQuarter($course, 1);
    cfxViewerUiResult(cfxViewerUiQuarter($course, 2), $rivalA);
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    cfxViewerUiComponent($student)
        ->assertSee('Rival Alpha')
        ->assertSee('Rival Beta')
        ->assertDontSee('Viewer Firm</button>', false)
        ->assertDontSee('Other Course Rival');
});

it('shows disclosed build phase quarters only', function () {
    $student = cfxViewerUiStudent();
    $course = cfxViewerUiCourse();
    $viewerFirm = cfxViewerUiFirm($course, 1, 'Viewer Firm');
    cfxViewerUiFirm($course, 2, 'Rival Firm');
    cfxViewerUiEnroll($student, $course, $viewerFirm);
    foreach (range(1, 7) as $quarterNumber) {
        cfxViewerUiQuarter($course, $quarterNumber);
    }
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    cfxViewerUiComponent($student)
        ->assertSee('Quarter 1')
        ->assertSee('Quarter 6')
        ->assertDontSee('Quarter 7');
});

it('can select a rival and disclosed quarter and show safe summary metrics', function () {
    $student = cfxViewerUiStudent();
    $course = cfxViewerUiCourse();
    $viewerFirm = cfxViewerUiFirm($course, 1, 'Viewer Firm');
    $rivalA = cfxViewerUiFirm($course, 2, 'Rival Alpha');
    $rivalB = cfxViewerUiFirm($course, 3, 'Rival Beta');
    $quarterOne = cfxViewerUiQuarter($course, 1);
    $quarterTwo = cfxViewerUiQuarter($course, 2);
    cfxViewerUiEnroll($student, $course, $viewerFirm);
    cfxViewerUiResult($quarterOne, $rivalA, [
        'is_p1_rev' => 10.0,
        'is_p2_rev' => 5.0,
        'cf_net_income' => 2.0,
    ]);
    cfxViewerUiResult($quarterTwo, $rivalB, [
        'is_p1_rev' => 700.0,
        'is_p2_rev' => 50.0,
        'cf_net_income' => 120.0,
        'bs_cash' => 1400.0,
        'n5_balance' => 250.0,
        'n5_cov_curr' => 3.5,
    ]);
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    cfxViewerUiComponent($student)
        ->call('selectRival', $rivalB->id)
        ->call('selectQuarter', $quarterTwo->id)
        ->assertSee('Rival Beta')
        ->assertSee('750.00')
        ->assertSee('120.00')
        ->assertSee('1,400.00')
        ->assertSee('250.00')
        ->assertSee('3.50')
        ->assertSee('Read-only rival statement summary generated from persisted results.');
});

it('shows safe missing state when EngineResult is absent', function () {
    $student = cfxViewerUiStudent();
    $course = cfxViewerUiCourse();
    $viewerFirm = cfxViewerUiFirm($course, 1, 'Viewer Firm');
    cfxViewerUiFirm($course, 2, 'Rival Firm');
    cfxViewerUiEnroll($student, $course, $viewerFirm);
    cfxViewerUiQuarter($course, 1);
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    cfxViewerUiComponent($student)
        ->assertSee('Result not available for the selected rival and quarter.')
        ->assertSee('Not available');
});

it('does not expose raw EngineResult json or editing controls', function () {
    $student = cfxViewerUiStudent();
    $course = cfxViewerUiCourse();
    $viewerFirm = cfxViewerUiFirm($course, 1, 'Viewer Firm');
    $rivalFirm = cfxViewerUiFirm($course, 2, 'Rival Firm');
    $quarter = cfxViewerUiQuarter($course, 1);
    cfxViewerUiEnroll($student, $course, $viewerFirm);
    cfxViewerUiResult($quarter, $rivalFirm, [
        'raw_secret_token' => 'RAW-SECRET-JSON',
    ]);
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    cfxViewerUiComponent($student)
        ->assertDontSee('RAW-SECRET-JSON')
        ->assertDontSee('raw_secret_token')
        ->assertDontSeeHtml('<input')
        ->assertDontSeeHtml('<textarea')
        ->assertDontSeeHtml('<select');
});

it('serves the route for an assigned student after disclosure', function () {
    $student = cfxViewerUiStudent();
    $course = cfxViewerUiCourse();
    $viewerFirm = cfxViewerUiFirm($course, 1, 'Viewer Firm');
    cfxViewerUiFirm($course, 2, 'Rival Firm');
    cfxViewerUiEnroll($student, $course, $viewerFirm);
    cfxViewerUiQuarter($course, 1);
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    $this->actingAs($student)
        ->get(route('student.cfx.rivals'))
        ->assertOk()
        ->assertSee('Rival Statements')
        ->assertSee('Rival Firm');
});
