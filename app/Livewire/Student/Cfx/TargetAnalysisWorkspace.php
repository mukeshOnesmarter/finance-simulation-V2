<?php

namespace App\Livewire\Student\Cfx;

use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\CfxTargetAnalysisDraft;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Services\Cfx\CfxStatementViewerService;
use App\Services\Cfx\CfxTargetAnalysisWorkspaceService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class TargetAnalysisWorkspace extends Component
{
    public ?Enrollment $enrollment = null;

    public ?string $selectedTargetFirmId = null;

    /**
     * @var array<string, string>
     */
    public array $analysis = [];

    public ?string $savedMessage = null;

    public ?string $targetSelectionError = null;

    public function mount(): void
    {
        $user = Auth::user();

        abort_unless($user?->hasRole(RoleName::STUDENT->value), 403);

        $this->enrollment = $user->enrollments()
            ->whereIn('state', [EnrollmentState::ASSIGNED->value, EnrollmentState::ACTIVE->value])
            ->with([
                'course.institution',
                'course.scenario.product',
                'assignedFirm',
            ])
            ->latest('assigned_at')
            ->latest('updated_at')
            ->first();

        $this->analysis = app(CfxTargetAnalysisWorkspaceService::class)->emptyAnalysis();
        $requestedTargetFirmId = request()->query('target_firm_id');

        if (is_string($requestedTargetFirmId) && $requestedTargetFirmId !== '') {
            $this->selectRequestedTarget($requestedTargetFirmId);

            return;
        }

        $this->selectDefaultTarget();
    }

    public function selectTarget(string $firmId): void
    {
        $this->selectedTargetFirmId = $firmId;
        $this->savedMessage = null;
        $this->targetSelectionError = null;
        $this->loadSelectedDraft(createIfMissing: true);
    }

    public function saveDraft(): void
    {
        $service = app(CfxTargetAnalysisWorkspaceService::class);
        $course = $this->enrollment?->course;
        $viewerFirm = $this->enrollment?->assignedFirm;
        $targetFirm = $this->selectedTarget($this->targets(app(CfxStatementViewerService::class)));

        if ($course === null || $viewerFirm === null || $targetFirm === null) {
            $this->addError('selectedTargetFirmId', 'Select a valid rival target before saving.');

            return;
        }

        try {
            $draft = $service->saveDraft($course, $viewerFirm, $targetFirm, $this->analysis, Auth::user());
        } catch (InvalidArgumentException $exception) {
            $this->addError('analysis', $exception->getMessage());

            return;
        }

        $this->analysis = $draft->analysis ?? $service->emptyAnalysis();
        $this->savedMessage = 'Target analysis draft saved.';
    }

    public function render(
        CfxStatementViewerService $statementViewerService,
        CfxTargetAnalysisWorkspaceService $workspaceService,
    ) {
        $course = $this->enrollment?->course;
        $viewerFirm = $this->enrollment?->assignedFirm;
        $canView = $course !== null && $statementViewerService->canViewRivalStatements($course);
        $targets = $this->targets($statementViewerService);
        $selectedTarget = $this->selectedTarget($targets);
        $drafts = $course !== null && $viewerFirm !== null
            ? $workspaceService->listDraftsForViewer($course, $viewerFirm)
            : collect();
        $selectedDraft = $this->selectedDraft($workspaceService, $selectedTarget);

        return view('livewire.student.cfx.target-analysis-workspace', [
            'course' => $course,
            'viewerFirm' => $viewerFirm,
            'canView' => $canView,
            'targets' => $targets,
            'selectedTarget' => $selectedTarget,
            'drafts' => $drafts,
            'selectedDraft' => $selectedDraft,
            'sections' => $workspaceService->sections(),
            'targetSelectionError' => $this->targetSelectionError,
        ]);
    }

    private function selectRequestedTarget(string $firmId): void
    {
        $targets = $this->targets(app(CfxStatementViewerService::class));
        $target = $targets->firstWhere('id', $firmId);

        if ($target === null) {
            $this->selectedTargetFirmId = null;
            $this->targetSelectionError = 'Selected target is not available for this workspace.';
            $this->analysis = app(CfxTargetAnalysisWorkspaceService::class)->emptyAnalysis();

            return;
        }

        $this->selectedTargetFirmId = $target->id;
        $this->targetSelectionError = null;
        $this->loadSelectedDraft(createIfMissing: true);
    }

    private function selectDefaultTarget(): void
    {
        $target = $this->targets(app(CfxStatementViewerService::class))->first();
        $this->selectedTargetFirmId = $target?->id;
        $this->loadSelectedDraft();
    }

    private function loadSelectedDraft(bool $createIfMissing = false): void
    {
        $service = app(CfxTargetAnalysisWorkspaceService::class);
        $target = $this->selectedTarget($this->targets(app(CfxStatementViewerService::class)));

        if ($createIfMissing && $this->enrollment?->course !== null && $this->enrollment->assignedFirm !== null && $target !== null) {
            $draft = $service->getOrCreateDraft($this->enrollment->course, $this->enrollment->assignedFirm, $target, Auth::user());
        } else {
            $draft = $this->selectedDraft($service, $target);
        }

        $this->analysis = $draft?->analysis ?? $service->emptyAnalysis();
    }

    /**
     * @return Collection<int, Firm>
     */
    private function targets(CfxStatementViewerService $statementViewerService): Collection
    {
        if ($this->enrollment?->course === null || $this->enrollment->assignedFirm === null) {
            return collect();
        }

        return $statementViewerService->getRivalFirms($this->enrollment->course, $this->enrollment->assignedFirm);
    }

    /**
     * @param Collection<int, Firm> $targets
     */
    private function selectedTarget(Collection $targets): ?Firm
    {
        if ($this->selectedTargetFirmId === null) {
            return null;
        }

        return $targets->firstWhere('id', $this->selectedTargetFirmId);
    }

    private function selectedDraft(CfxTargetAnalysisWorkspaceService $workspaceService, ?Firm $selectedTarget): ?CfxTargetAnalysisDraft
    {
        if ($this->enrollment?->course === null || $this->enrollment->assignedFirm === null || $selectedTarget === null) {
            return null;
        }

        return $workspaceService->getDraft($this->enrollment->course, $this->enrollment->assignedFirm, $selectedTarget);
    }
}
