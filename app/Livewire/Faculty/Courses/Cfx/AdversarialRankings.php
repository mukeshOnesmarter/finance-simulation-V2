<?php

namespace App\Livewire\Faculty\Courses\Cfx;

use App\Enums\PermissionName;
use App\Models\AcquisitionBid;
use App\Models\Course;
use App\Services\Cfx\CfxBidScoringService;
use App\Services\Cfx\CfxScenarioConfigService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class AdversarialRankings extends Component
{
    public Course $course;

    public bool $recalculated = false;

    public function mount(Course $course): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->course = $course->load('scenario');
    }

    public function recalculateScores(): void
    {
        if (! $this->isCfx()) {
            return;
        }

        $scoringService = app(CfxBidScoringService::class);

        $scoringService->scoreAllBidProximitiesForCourse($this->course);
        $scoringService->scoreAllBidCompositesForCourse($this->course);

        $this->recalculated = true;
    }

    public function render(CfxBidScoringService $scoringService)
    {
        $isCfx = $this->isCfx();

        return view('livewire.faculty.courses.cfx.adversarial-rankings', [
            'isCfx' => $isCfx,
            'rows' => $isCfx ? $this->rankingRows($scoringService) : collect(),
        ]);
    }

    public function formatMoney(mixed $value): string
    {
        return $value === null ? 'Not available' : '$'.number_format((float) $value, 2);
    }

    public function formatScore(mixed $value): string
    {
        return $value === null ? 'Not scored' : number_format((float) $value, 2);
    }

    public function formatWeight(mixed $value): string
    {
        return $value === null ? 'Not recorded' : number_format((float) $value * 100, 0).'%';
    }

    private function isCfx(): bool
    {
        $scenarioConfigService = app(CfxScenarioConfigService::class);

        return $scenarioConfigService->isCfx(
            $scenarioConfigService->fromScenario($this->course->scenario),
        );
    }

    private function rankingRows(CfxBidScoringService $scoringService): Collection
    {
        return AcquisitionBid::query()
            ->where('course_id', $this->course->id)
            ->with(['biddingFirm', 'targetFirm', 'score'])
            ->orderBy('submitted_at')
            ->orderBy('created_at')
            ->get()
            ->map(function (AcquisitionBid $bid) use ($scoringService): array {
                $score = $bid->score;
                $groundTruth = $scoringService->getGroundTruthForBid($bid);

                return [
                    'bid' => $bid,
                    'score' => $score,
                    'groundTruth' => $groundTruth,
                    'groundTruthValue' => $groundTruth?->adjusted_value ?? $groundTruth?->baseline_value,
                    'sortScore' => $score?->composite_score === null ? -1 : (float) $score->composite_score,
                ];
            })
            ->sortByDesc('sortScore')
            ->values();
    }
}
