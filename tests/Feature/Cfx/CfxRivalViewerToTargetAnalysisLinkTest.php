<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Cfx\CrossTeamStatementViewer;
use App\Models\Course;
use App\Models\CfxTargetAnalysisDraft;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxTargetAnalysisWorkspaceService;
use App\Services\Cfx\CfxTransitionService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxRivalAnalysisLinkStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxRivalAnalysisLinkScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxRivalAnalysisLinkCourse(): Course
{
    return Course::factory()->forScenario(cfxRivalAnalysisLinkScenario())->create([
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxRivalAnalysisLinkFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxRivalAnalysisLinkEnroll(User $student, Course $course, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
}

function cfxRivalAnalysisLinkDisclose(Course $course): void
{
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);
}

function cfxRivalAnalysisLinkFixture(bool $disclosed = true): array
{
    $student = cfxRivalAnalysisLinkStudent();
    $course = cfxRivalAnalysisLinkCourse();
    $viewerFirm = cfxRivalAnalysisLinkFirm($course, 1, 'Viewer Firm');
    $rivalAlpha = cfxRivalAnalysisLinkFirm($course, 2, 'Rival Alpha');
    $rivalBeta = cfxRivalAnalysisLinkFirm($course, 3, 'Rival Beta');
    cfxRivalAnalysisLinkEnroll($student, $course, $viewerFirm);

    if ($disclosed) {
        cfxRivalAnalysisLinkDisclose($course);
    }

    return [$student, $course, $viewerFirm, $rivalAlpha, $rivalBeta];
}

function cfxRivalAnalysisLinkViewer(User $student): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($student)->test(CrossTeamStatementViewer::class);
}

it('shows analyze target action after disclosure', function () {
    [$student] = cfxRivalAnalysisLinkFixture();

    cfxRivalAnalysisLinkViewer($student)
        ->assertSee('Analyze this target');
});

it('does not show analyze target action before disclosure', function () {
    [$student] = cfxRivalAnalysisLinkFixture(disclosed: false);

    cfxRivalAnalysisLinkViewer($student)
        ->assertSee('Rival statements are locked until the Build Phase disclosure event.')
        ->assertDontSee('Analyze this target');
});

it('links to the target analysis workspace with the selected rival firm id', function () {
    [$student, , , , $rivalBeta] = cfxRivalAnalysisLinkFixture();

    cfxRivalAnalysisLinkViewer($student)
        ->call('selectRival', $rivalBeta->id)
        ->assertSee('Analyze this target')
        ->assertSee(route('student.cfx.target-analysis', ['target_firm_id' => $rivalBeta->id]), false);
});

it('preselects a valid rival target from the query parameter', function () {
    [$student, , , , $rivalBeta] = cfxRivalAnalysisLinkFixture();

    $this->actingAs($student)
        ->get(route('student.cfx.target-analysis', ['target_firm_id' => $rivalBeta->id]))
        ->assertOk()
        ->assertSee('Analysis for Rival Beta')
        ->assertDontSee('Selected target is not available for this workspace.');
});

it('creates or loads the draft for a preselected rival target', function () {
    [$student, $course, $viewerFirm, $rivalAlpha] = cfxRivalAnalysisLinkFixture();

    $this->actingAs($student)
        ->get(route('student.cfx.target-analysis', ['target_firm_id' => $rivalAlpha->id]))
        ->assertOk()
        ->assertSee('Analysis for Rival Alpha');

    $draft = CfxTargetAnalysisDraft::query()->firstOrFail();

    expect($draft->course_id)->toBe($course->id)
        ->and($draft->viewer_firm_id)->toBe($viewerFirm->id)
        ->and($draft->target_firm_id)->toBe($rivalAlpha->id)
        ->and($draft->analysis)->toBe(app(CfxTargetAnalysisWorkspaceService::class)->emptyAnalysis());

    $this->actingAs($student)
        ->get(route('student.cfx.target-analysis', ['target_firm_id' => $rivalAlpha->id]))
        ->assertOk();

    expect(CfxTargetAnalysisDraft::query()->count())->toBe(1);
});

it('does not allow the current firm to be preselected as target', function () {
    [$student, , $viewerFirm] = cfxRivalAnalysisLinkFixture();

    $this->actingAs($student)
        ->get(route('student.cfx.target-analysis', ['target_firm_id' => $viewerFirm->id]))
        ->assertOk()
        ->assertSee('Selected target is not available for this workspace.')
        ->assertDontSee('Analysis for Viewer Firm');

    expect(CfxTargetAnalysisDraft::query()->count())->toBe(0);
});

it('does not allow another course firm to be preselected as target', function () {
    [$student] = cfxRivalAnalysisLinkFixture();
    $otherCourse = cfxRivalAnalysisLinkCourse();
    $otherCourseFirm = cfxRivalAnalysisLinkFirm($otherCourse, 9, 'Other Course Rival');

    $this->actingAs($student)
        ->get(route('student.cfx.target-analysis', ['target_firm_id' => $otherCourseFirm->id]))
        ->assertOk()
        ->assertSee('Selected target is not available for this workspace.')
        ->assertDontSee('Analysis for Other Course Rival');

    expect(CfxTargetAnalysisDraft::query()->count())->toBe(0);
});

it('shows safe missing state for an invalid target firm id without creating a draft', function () {
    [$student] = cfxRivalAnalysisLinkFixture();

    $this->actingAs($student)
        ->get(route('student.cfx.target-analysis', ['target_firm_id' => (string) Str::uuid()]))
        ->assertOk()
        ->assertSee('Selected target is not available for this workspace.')
        ->assertSee('Select a rival target');

    expect(CfxTargetAnalysisDraft::query()->count())->toBe(0);
});

it('keeps preselected drafts private to the viewer firm', function () {
    [$studentA, $course, $firmA, $firmB, $firmC] = cfxRivalAnalysisLinkFixture();
    $studentB = cfxRivalAnalysisLinkStudent();
    cfxRivalAnalysisLinkEnroll($studentB, $course, $firmB);

    app(CfxTargetAnalysisWorkspaceService::class)->saveDraft($course->refresh(), $firmA, $firmC, [
        'weakness_signals' => 'Private A note about C.',
    ], $studentA);

    $this->actingAs($studentB)
        ->get(route('student.cfx.target-analysis', ['target_firm_id' => $firmC->id]))
        ->assertOk()
        ->assertSee('Analysis for Rival Beta')
        ->assertDontSee('Private A note about C.');

    expect(CfxTargetAnalysisDraft::query()->where('viewer_firm_id', $firmA->id)->count())->toBe(1)
        ->and(CfxTargetAnalysisDraft::query()->where('viewer_firm_id', $firmB->id)->count())->toBe(1);
});
