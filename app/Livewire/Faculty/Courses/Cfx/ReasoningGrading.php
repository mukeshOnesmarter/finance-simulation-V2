<?php

namespace App\Livewire\Faculty\Courses\Cfx;

use App\Enums\PermissionName;
use App\Models\AcquisitionBid;
use App\Models\Course;
use App\Services\Cfx\CfxBidScoringService;
use App\Services\Cfx\CfxScenarioConfigService;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class ReasoningGrading extends Component
{
    public Course $course;

    /**
     * @var array<string, array<string, string>>
     */
    public array $grades = [];

    public ?string $savedBidId = null;

    public function mount(Course $course, CfxScenarioConfigService $scenarioConfigService): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->course = $course->load('scenario');

        if (! $scenarioConfigService->isCfx($scenarioConfigService->fromScenario($this->course->scenario))) {
            return;
        }

        $this->loadFormState();
    }

    public function saveGrades(string $bidId): void
    {
        $this->resetErrorBag();
        $bid = $this->bidForCourse($bidId);

        try {
            app(CfxBidScoringService::class)->gradeBidReasoning(
                $bid,
                $this->grades[$bidId] ?? [],
                Auth::user(),
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError("grades.{$bidId}", $exception->getMessage());

            return;
        }

        $this->savedBidId = $bidId;
        $this->loadFormState();
    }

    public function render(CfxScenarioConfigService $scenarioConfigService, CfxBidScoringService $scoringService)
    {
        $isCfx = $scenarioConfigService->isCfx($scenarioConfigService->fromScenario($this->course->scenario));

        return view('livewire.faculty.courses.cfx.reasoning-grading', [
            'isCfx' => $isCfx,
            'bids' => $isCfx ? $this->bids() : collect(),
            'sections' => $this->sectionLabels($scoringService),
        ]);
    }

    public function formatMoney(mixed $value): string
    {
        return $value === null ? 'No bid' : '$'.number_format((float) $value, 2);
    }

    public function formatScore(mixed $value): string
    {
        return $value === null ? 'Not scored' : number_format((float) $value, 2);
    }

    private function loadFormState(): void
    {
        foreach ($this->bids() as $bid) {
            $storedGrades = $bid->score?->reasoning_grades_by_section ?? [];

            foreach (app(CfxBidScoringService::class)->getRequiredReasoningSections() as $section) {
                $this->grades[$bid->id][$section] = array_key_exists($section, $storedGrades)
                    ? (string) ((float) $storedGrades[$section])
                    : '';
            }
        }
    }

    private function bidForCourse(string $bidId): AcquisitionBid
    {
        return AcquisitionBid::query()
            ->where('course_id', $this->course->id)
            ->whereKey($bidId)
            ->firstOrFail();
    }

    private function bids()
    {
        return AcquisitionBid::query()
            ->where('course_id', $this->course->id)
            ->with(['biddingFirm', 'targetFirm', 'score.gradedBy'])
            ->orderBy('submitted_at')
            ->orderBy('created_at')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    private function sectionLabels(CfxBidScoringService $scoringService): array
    {
        return collect($scoringService->getRequiredReasoningSections())
            ->mapWithKeys(fn (string $section): array => [$section => match ($section) {
                'weakness_signals' => 'Weakness Signals',
                'hidden_value' => 'Hidden Value',
                'accounting_elections' => 'Accounting Elections',
                'valuation_method' => 'Valuation Method and Assumptions',
            }])
            ->all();
    }
}
