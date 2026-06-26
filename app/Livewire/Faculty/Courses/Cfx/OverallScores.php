<?php

namespace App\Livewire\Faculty\Courses\Cfx;

use App\Enums\PermissionName;
use App\Models\Course;
use App\Models\CfxOverallScore;
use App\Models\Firm;
use App\Services\Cfx\CfxFinalResultsPublicationService;
use App\Services\Cfx\CfxOverallScoringService;
use App\Services\Cfx\CfxScenarioConfigService;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class OverallScores extends Component
{
    public Course $course;

    public bool $recalculated = false;

    public ?string $publicationMessage = null;

    public ?string $publicationError = null;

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

        app(CfxOverallScoringService::class)->scoreAllFirmsForCourse($this->course);

        $this->recalculated = true;
    }

    public function publishFinalResults(): void
    {
        $this->publicationMessage = null;
        $this->publicationError = null;

        try {
            $this->course = app(CfxFinalResultsPublicationService::class)
                ->publish($this->course, Auth::user())
                ->load('scenario');
        } catch (DomainException $exception) {
            $this->publicationError = $exception->getMessage();

            return;
        }

        $this->publicationMessage = 'Final CFX results published to students.';
    }

    public function unpublishFinalResults(): void
    {
        $this->publicationMessage = null;
        $this->publicationError = null;

        try {
            $this->course = app(CfxFinalResultsPublicationService::class)
                ->unpublish($this->course, Auth::user())
                ->load('scenario');
        } catch (DomainException $exception) {
            $this->publicationError = $exception->getMessage();

            return;
        }

        $this->publicationMessage = 'Final CFX results unpublished.';
    }

    public function render()
    {
        $isCfx = $this->isCfx();
        $publicationService = app(CfxFinalResultsPublicationService::class);

        return view('livewire.faculty.courses.cfx.overall-scores', [
            'isCfx' => $isCfx,
            'rows' => $isCfx ? $this->scoreRows() : collect(),
            'hasFirms' => $isCfx ? $this->hasFirms() : false,
            'hasAnyScore' => $isCfx ? $this->hasAnyScore() : false,
            'isPublished' => $isCfx && $publicationService->isPublished($this->course),
            'publicationState' => $isCfx ? $publicationService->stateForCourse($this->course) : [],
        ]);
    }

    public function formatScore(mixed $value): string
    {
        return $value === null ? 'Not scored' : number_format((float) $value, 2);
    }

    public function formatWeight(mixed $value): string
    {
        return $value === null ? 'Not recorded' : number_format((float) $value * 100, 0).'%';
    }

    public function formatOverallScore(?CfxOverallScore $score): string
    {
        if ($score === null) {
            return 'Not scored';
        }

        return $this->hasMissingComponents($score)
            ? 'Pending'
            : $this->formatScore($score->overall_score);
    }

    private function isCfx(): bool
    {
        $scenarioConfigService = app(CfxScenarioConfigService::class);

        return $scenarioConfigService->isCfx(
            $scenarioConfigService->fromScenario($this->course->scenario),
        );
    }

    /**
     * @return Collection<int, array{firm: Firm, score: CfxOverallScore|null, sortScore: float}>
     */
    private function scoreRows(): Collection
    {
        $scores = CfxOverallScore::query()
            ->where('course_id', $this->course->id)
            ->get()
            ->keyBy('firm_id');

        return Firm::query()
            ->where('course_id', $this->course->id)
            ->orderBy('firm_number')
            ->get()
            ->map(function (Firm $firm) use ($scores): array {
                $score = $scores->get($firm->id);

                return [
                    'firm' => $firm,
                    'score' => $score,
                    'sortScore' => $score === null || $this->hasMissingComponents($score) || $score->overall_score === null
                        ? -1.0
                        : (float) $score->overall_score,
                ];
            })
            ->sortByDesc('sortScore')
            ->values();
    }

    private function hasMissingComponents(CfxOverallScore $score): bool
    {
        return (bool) ($score->score_inputs['missing_build_score'] ?? false)
            || (bool) ($score->score_inputs['missing_adversarial_score'] ?? false)
            || (bool) ($score->score_inputs['missing_post_bid_score'] ?? false);
    }

    private function hasFirms(): bool
    {
        return Firm::query()
            ->where('course_id', $this->course->id)
            ->exists();
    }

    private function hasAnyScore(): bool
    {
        return CfxOverallScore::query()
            ->where('course_id', $this->course->id)
            ->exists();
    }
}
