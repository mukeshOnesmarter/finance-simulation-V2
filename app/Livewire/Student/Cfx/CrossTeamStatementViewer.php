<?php

namespace App\Livewire\Student\Cfx;

use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Services\Cfx\CfxStatementViewerService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CrossTeamStatementViewer extends Component
{
    public ?Enrollment $enrollment = null;

    public ?string $selectedRivalFirmId = null;

    public ?int $selectedQuarterId = null;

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

        $this->selectDefaults();
    }

    public function selectRival(string $firmId): void
    {
        $this->selectedRivalFirmId = $firmId;
    }

    public function selectQuarter(int $quarterId): void
    {
        $this->selectedQuarterId = $quarterId;
    }

    public function render(CfxStatementViewerService $viewerService)
    {
        $course = $this->enrollment?->course;
        $viewerFirm = $this->enrollment?->assignedFirm;
        $canView = $course !== null && $viewerService->canViewRivalStatements($course);
        $rivals = $this->rivals($viewerService);
        $quarters = $this->quarters($viewerService);
        $selectedRival = $this->selectedRival($rivals);
        $selectedQuarter = $this->selectedQuarter($quarters);
        $selectedResult = $this->selectedResult($viewerService, $selectedRival, $selectedQuarter);

        return view('livewire.student.cfx.cross-team-statement-viewer', [
            'course' => $course,
            'viewerFirm' => $viewerFirm,
            'canView' => $canView,
            'rivals' => $rivals,
            'quarters' => $quarters,
            'summaryRows' => $this->summaryRows($viewerService),
            'selectedRival' => $selectedRival,
            'selectedQuarter' => $selectedQuarter,
            'selectedResult' => $selectedResult,
            'selectedMetrics' => $this->metricsFor($selectedResult),
            'statementSummary' => $this->statementSummary($viewerService, $selectedRival, $selectedQuarter),
        ]);
    }

    private function selectDefaults(): void
    {
        $service = app(CfxStatementViewerService::class);
        $rival = $this->rivals($service)->first();
        $quarter = $this->quarters($service)->first();

        $this->selectedRivalFirmId = $rival?->id;
        $this->selectedQuarterId = $quarter?->id;
    }

    /**
     * @return Collection<int, Firm>
     */
    private function rivals(CfxStatementViewerService $viewerService): Collection
    {
        if ($this->enrollment?->course === null || $this->enrollment->assignedFirm === null) {
            return collect();
        }

        return $viewerService->getRivalFirms($this->enrollment->course, $this->enrollment->assignedFirm);
    }

    /**
     * @return Collection<int, CourseQuarter>
     */
    private function quarters(CfxStatementViewerService $viewerService): Collection
    {
        if ($this->enrollment?->course === null) {
            return collect();
        }

        return $viewerService->getDisclosedQuarters($this->enrollment->course);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function summaryRows(CfxStatementViewerService $viewerService): array
    {
        if ($this->enrollment?->course === null || $this->enrollment->assignedFirm === null) {
            return [];
        }

        return $viewerService->getRivalSummary($this->enrollment->course, $this->enrollment->assignedFirm);
    }

    /**
     * @param Collection<int, Firm> $rivals
     */
    private function selectedRival(Collection $rivals): ?Firm
    {
        return $rivals->firstWhere('id', $this->selectedRivalFirmId) ?? $rivals->first();
    }

    /**
     * @param Collection<int, CourseQuarter> $quarters
     */
    private function selectedQuarter(Collection $quarters): ?CourseQuarter
    {
        return $quarters->firstWhere('id', $this->selectedQuarterId) ?? $quarters->first();
    }

    private function selectedResult(CfxStatementViewerService $viewerService, ?Firm $selectedRival, ?CourseQuarter $selectedQuarter): ?EngineResult
    {
        if ($this->enrollment?->course === null || $this->enrollment->assignedFirm === null || $selectedRival === null || $selectedQuarter === null) {
            return null;
        }

        return $viewerService->getDisclosedResult(
            $this->enrollment->course,
            $this->enrollment->assignedFirm,
            $selectedRival,
            $selectedQuarter,
        );
    }

    /**
     * @return array<string, array<int, array{label: string, value: float|string|null}>>
     */
    private function statementSummary(CfxStatementViewerService $viewerService, ?Firm $selectedRival, ?CourseQuarter $selectedQuarter): array
    {
        if ($this->enrollment?->course === null || $this->enrollment->assignedFirm === null || $selectedRival === null || $selectedQuarter === null) {
            return [];
        }

        return $viewerService->getDisclosedStatementSummary(
            $this->enrollment->course,
            $this->enrollment->assignedFirm,
            $selectedRival,
            $selectedQuarter,
        );
    }

    /**
     * @return array<string, float|null>
     */
    private function metricsFor(?EngineResult $result): array
    {
        if ($result === null) {
            return [
                'net_revenue' => null,
                'net_income' => null,
                'cash' => null,
                'debt' => null,
                'current_ratio' => null,
            ];
        }

        $results = $result->results ?? [];

        return [
            'net_revenue' => $this->value($results, 'is_p1_rev') + $this->value($results, 'is_p2_rev'),
            'net_income' => $this->value($results, 'cf_net_income'),
            'cash' => $this->value($results, 'bs_cash'),
            'debt' => $this->value($results, 'n5_balance'),
            'current_ratio' => $this->value($results, 'n5_cov_curr'),
        ];
    }

    /**
     * @param array<string, mixed> $results
     */
    private function value(array $results, string $key): float
    {
        return (float) ($results[$key] ?? 0.0);
    }
}
