<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\PermissionName;
use App\Enums\CourseQuarterState;
use App\Models\Course;
use App\Services\Cfx\CfxFinalResultsPublicationService;
use App\Services\Cfx\CfxPhaseService;
use App\Services\Cfx\CfxScenarioConfigService;
use App\Services\Cfx\CfxTransitionService;
use App\Support\Faculty\FacultyCourseActionResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class CourseShow extends Component
{
    public Course $course;

    public string $currentFacultyRole;

    public function mount(Course $course): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->currentFacultyRole = $assignment->role;
        $this->course = $course->load([
            'institution',
            'scenario.product',
            'quarters' => fn ($query) => $query->orderBy('quarter_number'),
            'decisionEnablements.scenarioDecisionCategory',
            'primaryFaculty',
            'facultyAssignments.user',
            'firms' => fn ($query) => $query->orderBy('firm_number'),
        ]);
    }

    public function render(
        FacultyCourseActionResolver $actionResolver,
        CfxFinalResultsPublicationService $publicationService,
        CfxPhaseService $phaseService,
        CfxScenarioConfigService $scenarioConfigService,
        CfxTransitionService $transitionService,
    )
    {
        $isCfx = $this->isCfxCourse($scenarioConfigService);

        return view('livewire.faculty.courses.course-show', [
            'action' => $actionResolver->resolve($this->course->state, ['course' => $this->course->id]),
            'coFaculty' => $this->coFacultyUsers(),
            'decisionSummary' => $this->decisionEnablementSummary(),
            'isCfx' => $isCfx,
            'cfxWorkflowStatus' => $isCfx ? $this->cfxWorkflowStatus($publicationService, $phaseService, $scenarioConfigService, $transitionService) : null,
        ]);
    }

    public function prettyJson(mixed $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    /**
     * @return Collection<int, \App\Models\User>
     */
    private function coFacultyUsers(): Collection
    {
        return $this->course->facultyAssignments
            ->where('role', 'co')
            ->pluck('user')
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, array{quarter_number: int, enabled: int, read_only: int, total: int}>
     */
    private function decisionEnablementSummary(): Collection
    {
        return $this->course->decisionEnablements
            ->groupBy('quarter_number')
            ->sortKeys()
            ->map(fn (Collection $records, int|string $quarterNumber): array => [
                'quarter_number' => (int) $quarterNumber,
                'enabled' => $records->where('enabled', true)->count(),
                'read_only' => $records->where('read_only', true)->count(),
                'total' => $records->count(),
            ])
            ->values();
    }

    private function isCfxCourse(CfxScenarioConfigService $scenarioConfigService): bool
    {
        if ($this->course->scenario === null) {
            return false;
        }

        return $scenarioConfigService->isCfx($scenarioConfigService->fromScenario($this->course->scenario));
    }

    /**
     * @return array{phase: string, disclosure: string, publication: string}
     */
    private function cfxWorkflowStatus(
        CfxFinalResultsPublicationService $publicationService,
        CfxPhaseService $phaseService,
        CfxScenarioConfigService $scenarioConfigService,
        CfxTransitionService $transitionService,
    ): array {
        $openQuarter = $this->course->quarters->first(
            fn ($quarter): bool => $quarter->state === CourseQuarterState::OPEN,
        );
        $phaseLabel = 'No active CFX quarter';

        if ($openQuarter !== null && $this->course->scenario !== null) {
            $phaseConfig = $scenarioConfigService->getPhaseConfigForScenario($this->course->scenario);
            $phase = $phaseService->getPhaseForQuarter($openQuarter->quarter_number, $phaseConfig);
            $phaseLabel = match ($phase) {
                CfxPhaseService::PHASE_BUILD => 'Build phase active',
                CfxPhaseService::PHASE_ADVERSARIAL => 'Adversarial phase active',
                CfxPhaseService::PHASE_POST_BID => 'Post-Bid phase active',
                default => 'CFX phase active',
            };
        }

        return [
            'phase' => $phaseLabel,
            'disclosure' => $transitionService->hasBuildDisclosureOccurred($this->course)
                ? 'Build disclosure complete'
                : 'Build disclosure pending',
            'publication' => $publicationService->isPublished($this->course)
                ? 'Final results published'
                : 'Final results not published',
        ];
    }
}
