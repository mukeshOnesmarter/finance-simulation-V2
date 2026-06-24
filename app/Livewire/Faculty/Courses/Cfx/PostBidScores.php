<?php

namespace App\Livewire\Faculty\Courses\Cfx;

use App\Enums\PermissionName;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CfxPostBidScore;
use App\Models\Firm;
use App\Services\Cfx\CfxPhaseService;
use App\Services\Cfx\CfxPostBidScoringService;
use App\Services\Cfx\CfxScenarioConfigService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class PostBidScores extends Component
{
    public Course $course;

    public ?int $selectedQuarterId = null;

    public bool $recalculated = false;

    public function mount(Course $course): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->course = $course->load(['scenario', 'quarters']);
        $this->selectedQuarterId = $this->postBidQuarters()->first()?->id;
    }

    public function recalculateScores(): void
    {
        $quarter = $this->selectedQuarter();

        if (! $this->isCfx() || $quarter === null || ! $this->isPostBidQuarter($quarter)) {
            return;
        }

        app(CfxPostBidScoringService::class)->scoreAllPostBidCompositesForQuarter($this->course, $quarter);

        $this->recalculated = true;
    }

    public function render()
    {
        $isCfx = $this->isCfx();
        $postBidQuarters = $isCfx ? $this->postBidQuarters() : collect();
        $selectedQuarter = $this->selectedQuarter();
        $isSelectedPostBid = $selectedQuarter !== null && $this->isPostBidQuarter($selectedQuarter);

        return view('livewire.faculty.courses.cfx.post-bid-scores', [
            'isCfx' => $isCfx,
            'postBidQuarters' => $postBidQuarters,
            'selectedQuarter' => $selectedQuarter,
            'isSelectedPostBid' => $isSelectedPostBid,
            'rows' => $isCfx && $isSelectedPostBid ? $this->scoreRows($selectedQuarter) : collect(),
            'hasAnyScore' => $isCfx && $isSelectedPostBid ? $this->hasAnyScore($selectedQuarter) : false,
        ]);
    }

    public function formatScore(mixed $value): string
    {
        return $value === null ? 'Not scored' : number_format((float) $value, 2);
    }

    public function componentScore(?CfxPostBidScore $score, string $group, string $key): string
    {
        $value = $score?->score_inputs[$group][$key] ?? null;

        return $this->formatScore($value);
    }

    private function isCfx(): bool
    {
        $scenarioConfigService = app(CfxScenarioConfigService::class);

        return $scenarioConfigService->isCfx(
            $scenarioConfigService->fromScenario($this->course->scenario),
        );
    }

    /**
     * @return Collection<int, CourseQuarter>
     */
    private function postBidQuarters(): Collection
    {
        $phaseConfig = app(CfxScenarioConfigService::class)->getPhaseConfigForScenario($this->course->scenario);

        return $this->course->quarters
            ->filter(fn (CourseQuarter $quarter): bool => $this->isPostBidQuarter($quarter, $phaseConfig))
            ->sortBy('quarter_number')
            ->values();
    }

    private function selectedQuarter(): ?CourseQuarter
    {
        if ($this->selectedQuarterId === null) {
            return null;
        }

        return $this->course->quarters->firstWhere('id', (int) $this->selectedQuarterId);
    }

    /**
     * @param  array<string, int>|null  $phaseConfig
     */
    private function isPostBidQuarter(CourseQuarter $quarter, ?array $phaseConfig = null): bool
    {
        $phaseConfig ??= app(CfxScenarioConfigService::class)->getPhaseConfigForScenario($this->course->scenario);

        return app(CfxPhaseService::class)->isPostBidPhase($quarter->quarter_number, $phaseConfig);
    }

    /**
     * @return Collection<int, array{firm: Firm, score: CfxPostBidScore|null, sortScore: float, hasScore: bool}>
     */
    private function scoreRows(CourseQuarter $quarter): Collection
    {
        $scores = CfxPostBidScore::query()
            ->where('course_id', $this->course->id)
            ->where('course_quarter_id', $quarter->id)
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
                    'sortScore' => $score?->composite_score === null ? -1.0 : (float) $score->composite_score,
                    'hasScore' => $score !== null,
                ];
            })
            ->sortByDesc('sortScore')
            ->values();
    }

    private function hasAnyScore(CourseQuarter $quarter): bool
    {
        return CfxPostBidScore::query()
            ->where('course_id', $this->course->id)
            ->where('course_quarter_id', $quarter->id)
            ->exists();
    }
}
