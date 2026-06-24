<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Student\Cfx\TargetAnalysisWorkspace;
use App\Models\Course;
use App\Models\CfxTargetAnalysisDraft;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxTargetAnalysisWorkspaceService;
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

function cfxTargetAnalysisUiStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxTargetAnalysisUiScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxTargetAnalysisUiCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxTargetAnalysisUiCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxTargetAnalysisUiScenario())->create([
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxTargetAnalysisUiFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxTargetAnalysisUiEnroll(User $student, Course $course, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
}

function cfxTargetAnalysisUiDisclose(Course $course): void
{
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);
}

function cfxTargetAnalysisUiComponent(User $student): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($student)->test(TargetAnalysisWorkspace::class);
}

function cfxTargetAnalysisUiFixture(bool $disclosed = true, ?Scenario $scenario = null): array
{
    $student = cfxTargetAnalysisUiStudent();
    $course = cfxTargetAnalysisUiCourse($scenario);
    $viewerFirm = cfxTargetAnalysisUiFirm($course, 1, 'Viewer Firm');
    $rivalAlpha = cfxTargetAnalysisUiFirm($course, 2, 'Rival Alpha');
    $rivalBeta = cfxTargetAnalysisUiFirm($course, 3, 'Rival Beta');
    $otherCourse = cfxTargetAnalysisUiCourse();
    cfxTargetAnalysisUiFirm($otherCourse, 4, 'Other Course Rival');
    cfxTargetAnalysisUiEnroll($student, $course, $viewerFirm);

    if ($disclosed) {
        cfxTargetAnalysisUiDisclose($course);
    }

    return [$student, $course, $viewerFirm, $rivalAlpha, $rivalBeta];
}

it('registers the approved student CFX target analysis route', function () {
    expect(route('student.cfx.target-analysis'))->toContain('/student/cfx/target-analysis');
});

it('shows locked unavailable state for non CFX courses', function () {
    [$student] = cfxTargetAnalysisUiFixture(disclosed: true, scenario: cfxTargetAnalysisUiCfScenario());

    cfxTargetAnalysisUiComponent($student)
        ->assertSee('Target analysis workspace is locked until Build Phase disclosure.')
        ->assertDontSee('Select target');
});

it('shows locked state before disclosure', function () {
    [$student] = cfxTargetAnalysisUiFixture(disclosed: false);

    cfxTargetAnalysisUiComponent($student)
        ->assertSee('Target analysis workspace is locked until Build Phase disclosure.')
        ->assertDontSee('Select target');
});

it('shows rival target selector after disclosure and scopes targets', function () {
    [$student] = cfxTargetAnalysisUiFixture();

    cfxTargetAnalysisUiComponent($student)
        ->assertSee('Select target')
        ->assertSee('Rival Alpha')
        ->assertSee('Rival Beta')
        ->assertDontSee('Viewer Firm</button>', false)
        ->assertDontSee('Other Course Rival');
});

it('serves the target analysis route for an assigned student after disclosure', function () {
    [$student] = cfxTargetAnalysisUiFixture();

    $this->actingAs($student)
        ->get(route('student.cfx.target-analysis'))
        ->assertOk()
        ->assertSee('Target Analysis Workspace')
        ->assertSee('This draft is private to your team until bid submission.');
});

it('can select a rival and create an empty draft', function () {
    [$student, $course, $viewerFirm, $rivalAlpha] = cfxTargetAnalysisUiFixture();

    cfxTargetAnalysisUiComponent($student)
        ->call('selectTarget', $rivalAlpha->id)
        ->call('saveDraft')
        ->assertSee('Target analysis draft saved.')
        ->assertSet('selectedTargetFirmId', $rivalAlpha->id);

    $draft = CfxTargetAnalysisDraft::query()->firstOrFail();

    expect($draft->course_id)->toBe($course->id)
        ->and($draft->viewer_firm_id)->toBe($viewerFirm->id)
        ->and($draft->target_firm_id)->toBe($rivalAlpha->id)
        ->and($draft->analysis)->toBe(app(CfxTargetAnalysisWorkspaceService::class)->emptyAnalysis());
});

it('can save all four reasoning sections', function () {
    [$student, , , $rivalAlpha] = cfxTargetAnalysisUiFixture();

    cfxTargetAnalysisUiComponent($student)
        ->call('selectTarget', $rivalAlpha->id)
        ->set('analysis.weakness_signals', 'Weakness: cash conversion is slipping.')
        ->set('analysis.hidden_value', 'Hidden value: underused distribution capacity.')
        ->set('analysis.accounting_elections', 'Accounting: LIFO reserve creates comparability issue.')
        ->set('analysis.valuation_method_assumptions', 'Valuation: use conservative EBITDA multiple.')
        ->call('saveDraft')
        ->assertSee('Target analysis draft saved.');

    expect(CfxTargetAnalysisDraft::query()->firstOrFail()->analysis)->toBe([
        'weakness_signals' => 'Weakness: cash conversion is slipping.',
        'hidden_value' => 'Hidden value: underused distribution capacity.',
        'accounting_elections' => 'Accounting: LIFO reserve creates comparability issue.',
        'valuation_method_assumptions' => 'Valuation: use conservative EBITDA multiple.',
    ]);
});

it('partial save preserves existing sections', function () {
    [$student, , , $rivalAlpha] = cfxTargetAnalysisUiFixture();

    cfxTargetAnalysisUiComponent($student)
        ->call('selectTarget', $rivalAlpha->id)
        ->set('analysis.weakness_signals', 'Original weakness.')
        ->set('analysis.hidden_value', 'Original hidden value.')
        ->set('analysis.accounting_elections', 'Original accounting.')
        ->set('analysis.valuation_method_assumptions', 'Original valuation.')
        ->call('saveDraft');

    cfxTargetAnalysisUiComponent($student)
        ->call('selectTarget', $rivalAlpha->id)
        ->set('analysis.hidden_value', 'Updated hidden value only.')
        ->call('saveDraft')
        ->assertSee('Target analysis draft saved.');

    expect(CfxTargetAnalysisDraft::query()->firstOrFail()->analysis)->toBe([
        'weakness_signals' => 'Original weakness.',
        'hidden_value' => 'Updated hidden value only.',
        'accounting_elections' => 'Original accounting.',
        'valuation_method_assumptions' => 'Original valuation.',
    ]);
});

it('rejects overlong section values with a validation error', function () {
    [$student, , , $rivalAlpha] = cfxTargetAnalysisUiFixture();

    cfxTargetAnalysisUiComponent($student)
        ->call('selectTarget', $rivalAlpha->id)
        ->set('analysis.weakness_signals', str_repeat('x', 5001))
        ->call('saveDraft')
        ->assertHasErrors(['analysis'])
        ->assertSee('Weakness Signals must be 5000 characters or fewer.');
});

it('keeps drafts private to the owner firm', function () {
    [$studentA, $course, $firmA, $firmB] = cfxTargetAnalysisUiFixture();
    $studentB = cfxTargetAnalysisUiStudent();
    cfxTargetAnalysisUiEnroll($studentB, $course, $firmB);

    cfxTargetAnalysisUiComponent($studentA)
        ->call('selectTarget', $firmB->id)
        ->set('analysis.weakness_signals', 'Private A to B draft.')
        ->call('saveDraft');

    cfxTargetAnalysisUiComponent($studentB)
        ->assertDontSee('Private A to B draft.')
        ->assertDontSee('Rival Beta</span>', false);

    expect(CfxTargetAnalysisDraft::query()->where('viewer_firm_id', $firmA->id)->count())->toBe(1)
        ->and(CfxTargetAnalysisDraft::query()->where('viewer_firm_id', $firmB->id)->count())->toBe(0);
});

it('another firm can create an independent draft for the same target without seeing owner draft', function () {
    [$studentA, $course, , $firmB, $firmC] = cfxTargetAnalysisUiFixture();
    $studentB = cfxTargetAnalysisUiStudent();
    cfxTargetAnalysisUiEnroll($studentB, $course, $firmB);

    cfxTargetAnalysisUiComponent($studentA)
        ->call('selectTarget', $firmC->id)
        ->set('analysis.weakness_signals', 'A private target C note.')
        ->call('saveDraft');

    cfxTargetAnalysisUiComponent($studentB)
        ->call('selectTarget', $firmC->id)
        ->assertDontSee('A private target C note.')
        ->set('analysis.weakness_signals', 'B private target C note.')
        ->call('saveDraft');

    expect(CfxTargetAnalysisDraft::query()->where('target_firm_id', $firmC->id)->count())->toBe(2)
        ->and(CfxTargetAnalysisDraft::query()->pluck('analysis')->all()[0])->not->toBe(CfxTargetAnalysisDraft::query()->pluck('analysis')->all()[1]);
});

it('shows privacy notice and no bid submission controls', function () {
    [$student] = cfxTargetAnalysisUiFixture();

    cfxTargetAnalysisUiComponent($student)
        ->assertSee('This draft is private to your team until bid submission.')
        ->assertDontSee('Submit Bid')
        ->assertDontSee('Lock Bid')
        ->assertDontSee('DCF valuation')
        ->assertDontSee('Score bid');
});
