<?php

namespace App\Livewire\Student\Cfx;

use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\CfxOverallScore;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Services\Cfx\CfxFinalResultsPublicationService;
use App\Services\Cfx\CfxScenarioConfigService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class FinalResults extends Component
{
    public ?Enrollment $enrollment = null;

    public function mount(): void
    {
        $user = Auth::user();

        abort_unless($user?->hasRole(RoleName::STUDENT->value), 403);

        $this->enrollment = $user->enrollments()
            ->whereIn('state', [EnrollmentState::ASSIGNED->value, EnrollmentState::ACTIVE->value])
            ->with([
                'course.scenario.product',
                'assignedFirm',
            ])
            ->latest('assigned_at')
            ->latest('updated_at')
            ->first();
    }

    public function render(
        CfxFinalResultsPublicationService $publicationService,
        CfxScenarioConfigService $scenarioConfigService,
    ) {
        $course = $this->enrollment?->course;
        $firm = $this->enrollment?->assignedFirm;
        $isCfx = false;
        $isPublished = false;
        $result = null;

        if ($course !== null) {
            $isCfx = $scenarioConfigService->isCfx($scenarioConfigService->fromScenario($course->scenario));
            $isPublished = $isCfx && $publicationService->isPublished($course);
            $result = $isPublished && $firm !== null ? $this->resultForFirm($firm) : null;
        }

        return view('livewire.student.cfx.final-results', [
            'course' => $course,
            'firm' => $firm,
            'isCfx' => $isCfx,
            'isPublished' => $isPublished,
            'result' => $result,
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

    /**
     * @return array{score: CfxOverallScore|null, rank: int|null}|null
     */
    private function resultForFirm(Firm $firm): ?array
    {
        $course = $this->enrollment?->course;

        if ($course === null || $firm->course_id !== $course->id) {
            return null;
        }

        $rows = $this->rankedScores($course->id);
        $index = $rows->search(fn (CfxOverallScore $score): bool => $score->firm_id === $firm->id);

        if ($index === false) {
            return ['score' => null, 'rank' => null];
        }

        return [
            'score' => $rows->get($index),
            'rank' => $index + 1,
        ];
    }

    /**
     * @return Collection<int, CfxOverallScore>
     */
    private function rankedScores(string $courseId): Collection
    {
        return CfxOverallScore::query()
            ->where('course_id', $courseId)
            ->orderByDesc('overall_score')
            ->orderBy('firm_id')
            ->get()
            ->values();
    }
}
