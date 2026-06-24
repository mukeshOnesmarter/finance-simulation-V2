<?php

namespace App\Livewire\Student\Cfx;

use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\AcquisitionBid;
use App\Models\CourseQuarter;
use App\Models\CfxTargetAnalysisDraft;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Services\Cfx\CfxBidSubmissionService;
use App\Services\Cfx\CfxStatementViewerService;
use App\Services\Cfx\CfxTargetAnalysisWorkspaceService;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class BidSubmission extends Component
{
    public ?Enrollment $enrollment = null;

    public ?string $selectedTargetFirmId = null;

    public ?string $bidAmount = null;

    public ?string $financingMethod = null;

    /**
     * @var array<string, string>
     */
    public array $reasoning = [];

    public ?string $savedMessage = null;

    public function mount(CfxBidSubmissionService $bidService): void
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

        $this->reasoning = $this->emptyReasoning($bidService);
        $this->loadExistingBidOrDefaultTarget();
    }

  public function selectTarget(string $firmId): void

{

    $this->selectedTargetFirmId = $firmId;

    $this->savedMessage = null;

    $existingBid = $this->existingBidForSelectedTarget();

    if ($existingBid !== null) {

        $this->loadBidIntoForm($existingBid);

        return;

    }

    $this->bidAmount = null;

    $this->financingMethod = null;

    $this->reasoning = $this->emptyReasoning(

        app(CfxBidSubmissionService::class)

    );

    $this->prefillReasoningFromDraft();

}

    public function submitBid(): void
    {
        $bidService = app(CfxBidSubmissionService::class);
        $course = $this->enrollment?->course;
        $biddingFirm = $this->enrollment?->assignedFirm;
        $targetFirm = $this->selectedTarget($this->targets(app(CfxStatementViewerService::class)));

        if ($course === null || $biddingFirm === null || $targetFirm === null) {
            $this->addError('selectedTargetFirmId', 'Select a valid rival target before submitting.');

            return;
        }

        try {
            $bid = $bidService->submitBid($course, $biddingFirm, $targetFirm, [
                'bid_amount' => $this->bidAmount,
                'financing_method' => $this->financingMethod,
                'weakness_signals' => $this->reasoning['weakness_signals'] ?? '',
                'hidden_value' => $this->reasoning['hidden_value'] ?? '',
                'accounting_elections' => $this->reasoning['accounting_elections'] ?? '',
                'valuation_method_assumptions' => $this->reasoning['valuation_method_assumptions'] ?? '',
            ], Auth::user());
        } catch (DomainException $exception) {
            $this->addError('submission', $exception->getMessage());

            return;
        } catch (InvalidArgumentException $exception) {
            $this->addError('submission', $exception->getMessage());

            return;
        }

        $this->loadBidIntoForm($bid);
        $this->savedMessage = 'Acquisition bid submitted.';
    }

    public function render(
        CfxBidSubmissionService $bidService,
        CfxStatementViewerService $statementViewerService,
    ) {
        $course = $this->enrollment?->course;
        $biddingFirm = $this->enrollment?->assignedFirm;
        $existingBid = $this->existingBid();
        $submissionQuarter = $this->submissionQuarter($bidService);
        $canSubmit = $course !== null && $submissionQuarter !== null && $this->canSubmitInQuarter($bidService, $submissionQuarter);
        $targets = $this->targets($statementViewerService);
        $selectedTarget = $this->selectedTarget($targets);

        return view('livewire.student.cfx.bid-submission', [
            'course' => $course,
            'biddingFirm' => $biddingFirm,
            'existingBid' => $existingBid,
            'submissionQuarter' => $submissionQuarter,
            'canSubmit' => $canSubmit,
            'isLocked' => $existingBid?->locked_at !== null,
            'targets' => $targets,
            'selectedTarget' => $selectedTarget,
            'financingMethods' => $bidService->financingMethods(),
            'reasoningSections' => $bidService->reasoningSections(),
        ]);
    }

    private function loadExistingBidOrDefaultTarget(): void
    {
        $existingBid = $this->existingBid();

        if ($existingBid !== null) {
            $this->loadBidIntoForm($existingBid);

            return;
        }

        $target = $this->targets(app(CfxStatementViewerService::class))->first();
        $this->selectedTargetFirmId = $target?->id;
        $this->prefillReasoningFromDraft();
    }

    private function loadBidIntoForm(AcquisitionBid $bid): void
    {
        $this->selectedTargetFirmId = $bid->target_firm_id;
        $this->bidAmount = $bid->bid_amount;
        $this->financingMethod = $bid->financing_method;
        $this->reasoning = [
            'weakness_signals' => $bid->reasoning_weakness_signals ?? '',
            'hidden_value' => $bid->reasoning_hidden_value ?? '',
            'accounting_elections' => $bid->reasoning_accounting_elections ?? '',
            'valuation_method_assumptions' => $bid->reasoning_valuation_method ?? '',
        ];
    }

    private function prefillReasoningFromDraft(): void
    {
        $draft = $this->selectedTargetDraft(app(CfxTargetAnalysisWorkspaceService::class));

        if ($draft?->analysis === null) {
            return;
        }

        foreach (array_keys($this->reasoning) as $key) {
            $this->reasoning[$key] = is_string($draft->analysis[$key] ?? null) ? $draft->analysis[$key] : '';
        }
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

    private function selectedTargetDraft(CfxTargetAnalysisWorkspaceService $workspaceService): ?CfxTargetAnalysisDraft
    {
        $target = $this->selectedTarget($this->targets(app(CfxStatementViewerService::class)));

        if ($this->enrollment?->course === null || $this->enrollment->assignedFirm === null || $target === null) {
            return null;
        }

        return $workspaceService->getDraft($this->enrollment->course, $this->enrollment->assignedFirm, $target);
    }

    private function existingBid(): ?AcquisitionBid

    {

        $course = $this->enrollment?->course;

        $biddingFirm = $this->enrollment?->assignedFirm;

        if ($course === null || $biddingFirm === null) {

            return null;

        }

        return app(CfxBidSubmissionService::class)

            ->getBidForFirm($course, $biddingFirm);

    }

    private function existingBidForSelectedTarget(): ?AcquisitionBid

    {

        $course = $this->enrollment?->course;

        $biddingFirm = $this->enrollment?->assignedFirm;

        $target = $this->selectedTarget(

            $this->targets(app(CfxStatementViewerService::class))

        );

        if ($course === null || $biddingFirm === null || $target === null) {

            return null;

        }

        return app(CfxBidSubmissionService::class)

            ->getBidForTarget($course, $biddingFirm, $target);

    }

    private function submissionQuarter(CfxBidSubmissionService $bidService): ?CourseQuarter
    {
        $course = $this->enrollment?->course;

        if ($course === null) {
            return null;
        }

        return $course->quarters()
            ->orderBy('quarter_number')
            ->get()
            ->first(fn (CourseQuarter $quarter): bool => $this->canSubmitInQuarter($bidService, $quarter));
    }

    private function canSubmitInQuarter(CfxBidSubmissionService $bidService, CourseQuarter $quarter): bool
    {
        if ($this->enrollment?->course === null) {
            return false;
        }

        try {
            $bidService->assertBidSubmissionAvailable($this->enrollment->course, $quarter);
        } catch (DomainException) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    private function emptyReasoning(CfxBidSubmissionService $bidService): array
    {
        return array_fill_keys(array_keys($bidService->reasoningSections()), '');
    }
}
