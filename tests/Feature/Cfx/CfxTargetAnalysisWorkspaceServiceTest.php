<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CfxTargetAnalysisDraft;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxTargetAnalysisWorkspaceService;
use App\Services\Cfx\CfxTransitionService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxTargetAnalysisService(): CfxTargetAnalysisWorkspaceService
{
    return app(CfxTargetAnalysisWorkspaceService::class);
}

function cfxTargetAnalysisScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxTargetAnalysisCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxTargetAnalysisCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxTargetAnalysisScenario())->create([
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxTargetAnalysisFirm(Course $course, int $firmNumber, ?string $name = null): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name ?? "Firm {$firmNumber}",
    ]);
}

function cfxTargetAnalysisDisclose(Course $course): void
{
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);
}

function cfxTargetAnalysisPayload(array $overrides = []): array
{
    return array_merge([
        'weakness_signals' => 'Margins soften when service-level penalties rise.',
        'hidden_value' => 'Distribution investments are underappreciated.',
        'accounting_elections' => 'LIFO election may depress reported inventory.',
        'valuation_method_assumptions' => 'Use comparable EBITDA with conservative synergy case.',
    ], $overrides);
}

it('creates the target analysis draft schema with private per target uniqueness', function () {
    expect(Schema::hasTable('cfx_target_analysis_drafts'))->toBeTrue();

    foreach ([
        'id',
        'course_id',
        'viewer_firm_id',
        'target_firm_id',
        'analysis',
        'created_by_user_id',
        'updated_by_user_id',
        'created_at',
        'updated_at',
    ] as $column) {
        expect(Schema::hasColumn('cfx_target_analysis_drafts', $column))->toBeTrue();
    }
});

it('defines the four approved reasoning sections', function () {
    expect(cfxTargetAnalysisService()->sections())->toBe([
        'weakness_signals' => 'Weakness Signals',
        'hidden_value' => 'Hidden Value',
        'accounting_elections' => 'Accounting Elections',
        'valuation_method_assumptions' => 'Valuation Method and Assumptions',
    ]);
});

it('creates an empty private draft for a disclosed CFX rival target', function () {
    $course = cfxTargetAnalysisCourse();
    $viewerFirm = cfxTargetAnalysisFirm($course, 1, 'Viewer');
    $targetFirm = cfxTargetAnalysisFirm($course, 2, 'Target');
    $actor = User::factory()->create();
    cfxTargetAnalysisDisclose($course);

    $draft = cfxTargetAnalysisService()->getOrCreateDraft($course->refresh(), $viewerFirm, $targetFirm, $actor);

    expect($draft)->toBeInstanceOf(CfxTargetAnalysisDraft::class)
        ->and($draft->course_id)->toBe($course->id)
        ->and($draft->viewer_firm_id)->toBe($viewerFirm->id)
        ->and($draft->target_firm_id)->toBe($targetFirm->id)
        ->and($draft->analysis)->toBe(cfxTargetAnalysisService()->emptyAnalysis())
        ->and($draft->created_by_user_id)->toBe($actor->id)
        ->and($draft->updated_by_user_id)->toBe($actor->id);
});

it('reuses the same draft for the same viewer firm and target firm', function () {
    $course = cfxTargetAnalysisCourse();
    $viewerFirm = cfxTargetAnalysisFirm($course, 1);
    $targetFirm = cfxTargetAnalysisFirm($course, 2);
    cfxTargetAnalysisDisclose($course);

    $first = cfxTargetAnalysisService()->getOrCreateDraft($course->refresh(), $viewerFirm, $targetFirm);
    $second = cfxTargetAnalysisService()->getOrCreateDraft($course->refresh(), $viewerFirm, $targetFirm);

    expect($second->id)->toBe($first->id)
        ->and(CfxTargetAnalysisDraft::query()->count())->toBe(1);
});

it('supports multiple target drafts for one owner firm', function () {
    $course = cfxTargetAnalysisCourse();
    $firmA = cfxTargetAnalysisFirm($course, 1);
    $firmB = cfxTargetAnalysisFirm($course, 2);
    $firmC = cfxTargetAnalysisFirm($course, 3);
    cfxTargetAnalysisDisclose($course);

    $aTargetsB = cfxTargetAnalysisService()->saveDraft($course->refresh(), $firmA, $firmB, cfxTargetAnalysisPayload([
        'weakness_signals' => 'A sees B weakness.',
    ]));
    $aTargetsC = cfxTargetAnalysisService()->saveDraft($course->refresh(), $firmA, $firmC, cfxTargetAnalysisPayload([
        'weakness_signals' => 'A sees C weakness.',
    ]));

    expect($aTargetsB->id)->not->toBe($aTargetsC->id)
        ->and($aTargetsB->analysis['weakness_signals'])->toBe('A sees B weakness.')
        ->and($aTargetsC->analysis['weakness_signals'])->toBe('A sees C weakness.')
        ->and(cfxTargetAnalysisService()->listDraftsForViewer($course->refresh(), $firmA)->pluck('id')->all())
        ->toBe([$aTargetsB->id, $aTargetsC->id]);
});

it('allows the same target to be analyzed independently by multiple owner firms', function () {
    $course = cfxTargetAnalysisCourse();
    $firmA = cfxTargetAnalysisFirm($course, 1);
    $firmB = cfxTargetAnalysisFirm($course, 2);
    $firmC = cfxTargetAnalysisFirm($course, 3);
    cfxTargetAnalysisDisclose($course);

    $aTargetsC = cfxTargetAnalysisService()->saveDraft($course->refresh(), $firmA, $firmC, cfxTargetAnalysisPayload([
        'weakness_signals' => 'A sees C weakness.',
    ]));
    $bTargetsC = cfxTargetAnalysisService()->saveDraft($course->refresh(), $firmB, $firmC, cfxTargetAnalysisPayload([
        'weakness_signals' => 'B sees C weakness.',
    ]));

    expect($aTargetsC->id)->not->toBe($bTargetsC->id)
        ->and($aTargetsC->target_firm_id)->toBe($firmC->id)
        ->and($bTargetsC->target_firm_id)->toBe($firmC->id)
        ->and($aTargetsC->analysis['weakness_signals'])->toBe('A sees C weakness.')
        ->and($bTargetsC->analysis['weakness_signals'])->toBe('B sees C weakness.');
});

it('saves and normalizes the four reasoning sections', function () {
    $course = cfxTargetAnalysisCourse();
    $viewerFirm = cfxTargetAnalysisFirm($course, 1);
    $targetFirm = cfxTargetAnalysisFirm($course, 2);
    $actor = User::factory()->create();
    cfxTargetAnalysisDisclose($course);

    $draft = cfxTargetAnalysisService()->saveDraft($course->refresh(), $viewerFirm, $targetFirm, [
        'weakness_signals' => '  Working capital pressure  ',
        'hidden_value' => 'Unused capacity',
        'accounting_elections' => 'LIFO reserve',
        'valuation_method_assumptions' => 'Comparable multiple',
    ], $actor);

    expect($draft->analysis)->toBe([
        'weakness_signals' => 'Working capital pressure',
        'hidden_value' => 'Unused capacity',
        'accounting_elections' => 'LIFO reserve',
        'valuation_method_assumptions' => 'Comparable multiple',
    ])
        ->and($draft->updated_by_user_id)->toBe($actor->id);
});

it('preserves existing sections during partial updates', function () {
    $course = cfxTargetAnalysisCourse();
    $viewerFirm = cfxTargetAnalysisFirm($course, 1);
    $targetFirm = cfxTargetAnalysisFirm($course, 2);
    cfxTargetAnalysisDisclose($course);

    cfxTargetAnalysisService()->saveDraft($course->refresh(), $viewerFirm, $targetFirm, cfxTargetAnalysisPayload());
    $draft = cfxTargetAnalysisService()->saveDraft($course->refresh(), $viewerFirm, $targetFirm, [
        'hidden_value' => 'Updated hidden value only.',
    ]);

    expect($draft->analysis)->toBe([
        'weakness_signals' => 'Margins soften when service-level penalties rise.',
        'hidden_value' => 'Updated hidden value only.',
        'accounting_elections' => 'LIFO election may depress reported inventory.',
        'valuation_method_assumptions' => 'Use comparable EBITDA with conservative synergy case.',
    ]);
});

it('fills omitted sections with blanks for new draft safety', function () {
    $course = cfxTargetAnalysisCourse();
    $viewerFirm = cfxTargetAnalysisFirm($course, 1);
    $targetFirm = cfxTargetAnalysisFirm($course, 2);
    cfxTargetAnalysisDisclose($course);

    $draft = cfxTargetAnalysisService()->getOrCreateDraft($course->refresh(), $viewerFirm, $targetFirm);

    expect($draft->analysis)->toBe([
        'weakness_signals' => '',
        'hidden_value' => '',
        'accounting_elections' => '',
        'valuation_method_assumptions' => '',
    ]);
});

it('rejects unknown non text and oversized section values', function () {
    $course = cfxTargetAnalysisCourse();
    $viewerFirm = cfxTargetAnalysisFirm($course, 1);
    $targetFirm = cfxTargetAnalysisFirm($course, 2);
    cfxTargetAnalysisDisclose($course);

    expect(fn () => cfxTargetAnalysisService()->saveDraft($course->refresh(), $viewerFirm, $targetFirm, [
        'unexpected_key' => 'not allowed',
    ]))->toThrow(InvalidArgumentException::class, 'Unknown CFX target analysis section: unexpected_key.');

    expect(fn () => cfxTargetAnalysisService()->saveDraft($course->refresh(), $viewerFirm, $targetFirm, [
        'weakness_signals' => ['not text'],
    ]))->toThrow(InvalidArgumentException::class, 'Weakness Signals must be text.');

    expect(fn () => cfxTargetAnalysisService()->saveDraft($course->refresh(), $viewerFirm, $targetFirm, [
        'weakness_signals' => str_repeat('x', 5001),
    ]))->toThrow(InvalidArgumentException::class, 'Weakness Signals must be 5000 characters or fewer.');
});

it('does not let one firm list another firm drafts', function () {
    $course = cfxTargetAnalysisCourse();
    $firmA = cfxTargetAnalysisFirm($course, 1);
    $firmB = cfxTargetAnalysisFirm($course, 2);
    $firmC = cfxTargetAnalysisFirm($course, 3);
    cfxTargetAnalysisDisclose($course);

    $aDraft = cfxTargetAnalysisService()->saveDraft($course->refresh(), $firmA, $firmB, cfxTargetAnalysisPayload([
        'weakness_signals' => 'Private A draft.',
    ]));
    $bDraft = cfxTargetAnalysisService()->saveDraft($course->refresh(), $firmB, $firmC, cfxTargetAnalysisPayload([
        'weakness_signals' => 'Private B draft.',
    ]));

    expect(cfxTargetAnalysisService()->listDraftsForViewer($course->refresh(), $firmA)->pluck('id')->all())
        ->toBe([$aDraft->id])
        ->and(cfxTargetAnalysisService()->listDraftsForViewer($course->refresh(), $firmA)->pluck('id'))
        ->not->toContain($bDraft->id)
        ->and(cfxTargetAnalysisService()->listDraftsForViewer($course->refresh(), $firmB)->pluck('id')->all())
        ->toBe([$bDraft->id]);
});

it('blocks target analysis for non CFX and pre disclosure courses', function () {
    $cfCourse = cfxTargetAnalysisCourse(cfxTargetAnalysisCfScenario());
    $cfViewer = cfxTargetAnalysisFirm($cfCourse, 1);
    $cfTarget = cfxTargetAnalysisFirm($cfCourse, 2);
    cfxTargetAnalysisDisclose($cfCourse);

    expect(cfxTargetAnalysisService()->canUseWorkspace($cfCourse->refresh(), $cfViewer, $cfTarget))->toBeFalse();
    expect(fn () => cfxTargetAnalysisService()->getOrCreateDraft($cfCourse->refresh(), $cfViewer, $cfTarget))
        ->toThrow(DomainException::class);

    $cfxCourse = cfxTargetAnalysisCourse();
    $cfxViewer = cfxTargetAnalysisFirm($cfxCourse, 1);
    $cfxTarget = cfxTargetAnalysisFirm($cfxCourse, 2);

    expect(cfxTargetAnalysisService()->canUseWorkspace($cfxCourse, $cfxViewer, $cfxTarget))->toBeFalse();
    expect(fn () => cfxTargetAnalysisService()->getOrCreateDraft($cfxCourse, $cfxViewer, $cfxTarget))
        ->toThrow(DomainException::class);
});

it('blocks self firm and cross course target analysis drafts', function () {
    $course = cfxTargetAnalysisCourse();
    $viewerFirm = cfxTargetAnalysisFirm($course, 1);
    $targetFirm = cfxTargetAnalysisFirm($course, 2);
    $otherCourse = cfxTargetAnalysisCourse();
    $otherCourseFirm = cfxTargetAnalysisFirm($otherCourse, 1);
    cfxTargetAnalysisDisclose($course);

    expect(cfxTargetAnalysisService()->canUseWorkspace($course->refresh(), $viewerFirm, $viewerFirm))->toBeFalse()
        ->and(cfxTargetAnalysisService()->canUseWorkspace($course->refresh(), $viewerFirm, $otherCourseFirm))->toBeFalse();

    expect(fn () => cfxTargetAnalysisService()->getOrCreateDraft($course->refresh(), $viewerFirm, $viewerFirm))
        ->toThrow(DomainException::class);
    expect(fn () => cfxTargetAnalysisService()->getOrCreateDraft($course->refresh(), $viewerFirm, $otherCourseFirm))
        ->toThrow(DomainException::class);

    cfxTargetAnalysisService()->getOrCreateDraft($course->refresh(), $viewerFirm, $targetFirm);
    expect(CfxTargetAnalysisDraft::query()->count())->toBe(1);
});

it('does not create engine results or bid records while saving analysis drafts', function () {
    $course = cfxTargetAnalysisCourse();
    $viewerFirm = cfxTargetAnalysisFirm($course, 1);
    $targetFirm = cfxTargetAnalysisFirm($course, 2);
    cfxTargetAnalysisDisclose($course);

    cfxTargetAnalysisService()->saveDraft($course->refresh(), $viewerFirm, $targetFirm, cfxTargetAnalysisPayload());

    expect(\App\Models\EngineResult::query()->count())->toBe(0)
        ->and(CfxTargetAnalysisDraft::query()->count())->toBe(1)
        ->and(Schema::hasTable('cfx_bids'))->toBeFalse();
});
