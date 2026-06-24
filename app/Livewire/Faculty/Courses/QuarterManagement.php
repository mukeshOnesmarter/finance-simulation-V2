<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\FirmQuarterDecision;
use App\Notifications\QuarterOpenedForStudents;
use App\Services\Cfx\CfxBidScoringService;
use App\Services\Cfx\CfxBidSubmissionService;
use App\Services\Cfx\CfxFinancingImpactService;
use App\Services\Cfx\CfxOverallScoringService;
use App\Services\Cfx\CfxPhaseService;
use App\Services\Cfx\CfxPostBidScoringService;
use App\Services\Cfx\CfxScenarioConfigService;
use App\Services\Cfx\CfxTransitionService;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class QuarterManagement extends Component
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
        $this->course = $this->loadCourse($course);
    }

    public function openNextQuarter(): void
    {
        $user = Auth::user();

        DB::transaction(function () use ($user): void {
            $course = Course::query()
                ->whereKey($this->course->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($course->state, [CourseState::DEPLOYED_TO_STUDENTS, CourseState::ACTIVE], true)) {
                throw ValidationException::withMessages([
                    'quarter' => 'This course is not ready for quarter opening.',
                ]);
            }

            $quarter = $course->quarters()
                ->where('state', CourseQuarterState::LOCKED->value)
                ->orderBy('quarter_number')
                ->lockForUpdate()
                ->first();

            if ($quarter === null) {
                throw ValidationException::withMessages([
                    'quarter' => 'There are no locked quarters left to open.',
                ]);
            }

            $quarter->openForDecisions($user, 'Quarter opened for student decisions');

            $financingImpactService = app(CfxFinancingImpactService::class);
            if ($financingImpactService->shouldApplyOnQuarterTransition($course, $quarter->refresh())) {
                $financingImpactService->applyAllForCourse($course, $quarter->refresh(), $user);
            }

            if ($course->state === CourseState::DEPLOYED_TO_STUDENTS) {
                $course->advanceToActive($user, 'First quarter opened');
            }

            $assignedEnrollments = $this->assignedStudentEnrollmentsForQuarterNotification($course);
            $batchId = (string) Str::uuid();

            foreach ($assignedEnrollments as $enrollment) {
                $enrollment->user->notify(
                    (new QuarterOpenedForStudents($course, $quarter, $batchId, $user))->afterCommit()
                );
            }

            activity('quarter_opened')
                ->performedOn($quarter)
                ->causedBy($user)
                ->withProperties([
                    'course_id' => $course->id,
                    'quarter_id' => $quarter->id,
                    'quarter_number' => $quarter->quarter_number,
                    'batch_id' => $batchId,
                    'notified_student_count' => $assignedEnrollments->count(),
                    'source' => 'quarter_opened_notification',
                ])
                ->log('quarter opened notifications dispatched');
        });

        $this->course = $this->loadCourse(Course::query()->findOrFail($this->course->id));
        $this->dispatch('quarter-opened');
    }

    public function closeCurrentQuarter(): void
    {
        $user = Auth::user();

        DB::transaction(function () use ($user): void {
            $course = Course::query()
                ->whereKey($this->course->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($course->state !== CourseState::ACTIVE) {
                throw ValidationException::withMessages([
                    'quarter' => 'Only active courses can close quarters.',
                ]);
            }

            $quarter = $course->quarters()
                ->where('state', CourseQuarterState::OPEN->value)
                ->orderBy('quarter_number')
                ->lockForUpdate()
                ->first();

            if ($quarter === null) {
                throw ValidationException::withMessages([
                    'quarter' => 'There is no open quarter to close.',
                ]);
            }

            FirmQuarterDecision::query()
                ->where('course_quarter_id', $quarter->id)
                ->whereNull('locked_at')
                ->update([
                    'locked_at' => now(),
                    'updated_at' => now(),
                ]);

            $engine = app(ManufacturingCFEngine::class);
            $results = $engine->calculate($quarter);
            $persisted = $engine->persistEngineResults($quarter, $results, $user);

            $quarter->closeForDecisions($user, 'Quarter closed and engine results generated');

            $transitionService = app(CfxTransitionService::class);
            if ($transitionService->shouldTriggerBuildDisclosure($course, $quarter->refresh())) {
                $transitionService->triggerBuildDisclosure($course, $user);
            }

            $bidSubmissionService = app(CfxBidSubmissionService::class);
            if ($bidSubmissionService->shouldLockBidsOnQuarterClose($course, $quarter->refresh())) {
                $bidSubmissionService->lockAllBidsForCourse($course, $user);

                $bidScoringService = app(CfxBidScoringService::class);
                $bidScoringService->scoreAllBidProximitiesForCourse($course->refresh());
                $bidScoringService->scoreAllBidCompositesForCourse($course->refresh());
            }

            $this->scoreCfxPostBidAndOverallIfReady($course->refresh(), $quarter->refresh());

            activity('engine_run')
                ->performedOn($quarter)
                ->causedBy($user)
                ->withProperties([
                    'course_id' => $course->id,
                    'course_quarter_id' => $quarter->id,
                    'quarter_number' => $quarter->quarter_number,
                    'firm_count' => count($results),
                    'engine_result_count' => $persisted->count(),
                    'source' => 'quarter_close',
                ])
                ->log('manufacturing cf engine results generated');
        });

        $this->course = $this->loadCourse(Course::query()->findOrFail($this->course->id));
        $this->dispatch('quarter-closed');
    }

    public function render()
    {
        return view('livewire.faculty.courses.quarter-management', [
            'canOpenQuarter' => $this->canOpenQuarter(),
            'canCloseQuarter' => $this->canCloseQuarter(),
            'nextLockedQuarter' => $this->nextLockedQuarterNumber(),
            'openQuarter' => $this->openQuarter(),
        ]);
    }

    /**
     * @return Collection<int, \App\Models\Enrollment>
     */
    private function assignedStudentEnrollmentsForQuarterNotification(Course $course): Collection
    {
        return Enrollment::query()
            ->with(['user'])
            ->where('course_id', $course->id)
            ->whereIn('state', [EnrollmentState::ASSIGNED->value, EnrollmentState::ACTIVE->value])
            ->whereNotNull('assigned_to_firm_id')
            ->whereNotNull('user_id')
            ->whereHas('user', fn ($query) => $query->role(RoleName::STUDENT->value))
            ->lockForUpdate()
            ->get()
            ->unique('user_id')
            ->values();
    }

    private function loadCourse(Course $course): Course
    {
        return $course->load([
            'institution',
            'scenario.product',
            'quarters' => fn ($query) => $query->withCount('engineResults')->orderBy('quarter_number'),
            'primaryFaculty',
            'facultyAssignments.user',
        ]);
    }

    private function canOpenQuarter(): bool
    {
        return in_array($this->course->state, [CourseState::DEPLOYED_TO_STUDENTS, CourseState::ACTIVE], true)
            && $this->course->quarters->contains(fn ($quarter): bool => $quarter->state === CourseQuarterState::LOCKED);
    }

    private function canCloseQuarter(): bool
    {
        return $this->course->state === CourseState::ACTIVE
            && $this->openQuarter() !== null;
    }

    private function openQuarter(): ?CourseQuarter
    {
        return $this->course->quarters
            ->where('state', CourseQuarterState::OPEN)
            ->sortBy('quarter_number')
            ->first();
    }

    private function nextLockedQuarterNumber(): ?int
    {
        return $this->course->quarters
            ->where('state', CourseQuarterState::LOCKED)
            ->sortBy('quarter_number')
            ->first()
            ?->quarter_number;
    }

    private function scoreCfxPostBidAndOverallIfReady(Course $course, CourseQuarter $quarter): void
    {
        $course->loadMissing('scenario');

        $scenarioConfigService = app(CfxScenarioConfigService::class);
        $config = $scenarioConfigService->fromScenario($course->scenario);

        if (! $scenarioConfigService->isCfx($config)) {
            return;
        }

        if (! app(CfxPhaseService::class)->isPostBidPhase($quarter->quarter_number, $scenarioConfigService->getPhaseConfig($config))) {
            return;
        }

        app(CfxPostBidScoringService::class)->scoreAllPostBidCompositesForQuarter($course, $quarter);
        app(CfxOverallScoringService::class)->scoreAllFirmsForCourse($course);
    }
}
