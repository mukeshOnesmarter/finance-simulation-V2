<?php

namespace App\Support\Certification;

use App\Enums\CourseQuarterState;
use App\Enums\EnrollmentState;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use Illuminate\Support\Collection;

class CertificationReadinessEvaluator
{
    /**
     * @return array{
     *     course_ready: bool,
     *     latest_closed_quarter: ?CourseQuarter,
     *     firm_count: int,
     *     firm_ready_count: int,
     *     student_count: int,
     *     student_ready_count: int,
     *     blockers: array<int, string>,
     *     firms: array<int, array{firm_id: string, firm_name: string, active_member_count: int, has_engine_result: bool, ready: bool, blockers: array<int, string>}>,
     *     students: array<int, array{user_id: ?string, student_name: string, student_email: string, enrollment_id: string, enrollment_state: string, firm_id: ?string, firm_name: ?string, ready: bool, blockers: array<int, string>}>
     * }
     */
    public function evaluate(Course $course): array
    {
        $latestClosedQuarter = $this->latestClosedQuarter($course);
        $engineResultsByFirm = $this->engineResultsByFirm($latestClosedQuarter);
        $firms = $this->firms($course);
        $enrollments = $this->enrollments($course);

        $firmRows = $firms
            ->map(fn (Firm $firm): array => $this->firmReadiness($firm, $latestClosedQuarter, $engineResultsByFirm))
            ->values()
            ->all();

        $studentRows = $enrollments
            ->map(fn (Enrollment $enrollment): array => $this->studentReadiness($enrollment, $latestClosedQuarter, $engineResultsByFirm))
            ->values()
            ->all();

        $courseBlockers = $this->courseBlockers($latestClosedQuarter, $firmRows, $studentRows);
        $firmReadyCount = collect($firmRows)->where('ready', true)->count();
        $studentReadyCount = collect($studentRows)->where('ready', true)->count();

        return [
            'course_ready' => $latestClosedQuarter !== null
                && $courseBlockers === []
                && $firmReadyCount === count($firmRows)
                && $studentReadyCount === count($studentRows),
            'latest_closed_quarter' => $latestClosedQuarter,
            'firm_count' => count($firmRows),
            'firm_ready_count' => $firmReadyCount,
            'student_count' => count($studentRows),
            'student_ready_count' => $studentReadyCount,
            'blockers' => $courseBlockers,
            'firms' => $firmRows,
            'students' => $studentRows,
        ];
    }

    private function latestClosedQuarter(Course $course): ?CourseQuarter
    {
        return $course->quarters()
            ->where('state', CourseQuarterState::CLOSED->value)
            ->orderByDesc('quarter_number')
            ->first();
    }

    /**
     * @return Collection<string, EngineResult>
     */
    private function engineResultsByFirm(?CourseQuarter $quarter): Collection
    {
        if ($quarter === null) {
            return collect();
        }

        return $quarter->engineResults()
            ->get()
            ->keyBy('firm_id');
    }

    /**
     * @return Collection<int, Firm>
     */
    private function firms(Course $course): Collection
    {
        return $course->firms()
            ->withCount('activeMembers')
            ->orderBy('firm_number')
            ->get();
    }

    /**
     * @return Collection<int, Enrollment>
     */
    private function enrollments(Course $course): Collection
    {
        return $course->enrollments()
            ->with(['user', 'assignedFirm'])
            ->orderBy('created_at')
            ->get();
    }

    /**
     * @param  Collection<string, EngineResult>  $engineResultsByFirm
     * @return array{firm_id: string, firm_name: string, active_member_count: int, has_engine_result: bool, ready: bool, blockers: array<int, string>}
     */
    private function firmReadiness(Firm $firm, ?CourseQuarter $latestClosedQuarter, Collection $engineResultsByFirm): array
    {
        $blockers = [];
        $activeMemberCount = (int) ($firm->active_members_count ?? 0);
        $hasEngineResult = $latestClosedQuarter !== null && $engineResultsByFirm->has($firm->id);

        if ($latestClosedQuarter === null) {
            $blockers[] = 'no_closed_quarter';
        }

        if ($activeMemberCount < 1) {
            $blockers[] = 'no_active_firm_members';
        }

        if (! $hasEngineResult) {
            $blockers[] = 'missing_engine_result';
        }

        return [
            'firm_id' => $firm->id,
            'firm_name' => $firm->name,
            'active_member_count' => $activeMemberCount,
            'has_engine_result' => $hasEngineResult,
            'ready' => $blockers === [],
            'blockers' => $blockers,
        ];
    }

    /**
     * @param  Collection<string, EngineResult>  $engineResultsByFirm
     * @return array{user_id: ?string, student_name: string, student_email: string, enrollment_id: string, enrollment_state: string, firm_id: ?string, firm_name: ?string, ready: bool, blockers: array<int, string>}
     */
    private function studentReadiness(Enrollment $enrollment, ?CourseQuarter $latestClosedQuarter, Collection $engineResultsByFirm): array
    {
        $blockers = [];
        $isAssignedOrActive = in_array($enrollment->state, [EnrollmentState::ASSIGNED, EnrollmentState::ACTIVE], true);
        $firmId = $enrollment->assigned_to_firm_id;

        if ($latestClosedQuarter === null) {
            $blockers[] = 'no_closed_quarter';
        }

        if (! $isAssignedOrActive) {
            $blockers[] = 'enrollment_not_assigned_or_active';
        }

        if ($firmId === null) {
            $blockers[] = 'no_assigned_firm';
        } elseif (! $engineResultsByFirm->has($firmId)) {
            $blockers[] = 'missing_engine_result';
        }

        return [
            'user_id' => $enrollment->user_id,
            'student_name' => $enrollment->user?->name ?? 'Unknown student',
            'student_email' => $enrollment->user?->email ?? 'No email recorded',
            'enrollment_id' => $enrollment->id,
            'enrollment_state' => $enrollment->state->value,
            'firm_id' => $firmId,
            'firm_name' => $enrollment->assignedFirm?->name,
            'ready' => $blockers === [],
            'blockers' => $blockers,
        ];
    }

    /**
     * @param  array<int, array{ready: bool, blockers: array<int, string>}>  $firmRows
     * @param  array<int, array{ready: bool, blockers: array<int, string>}>  $studentRows
     * @return array<int, string>
     */
    private function courseBlockers(?CourseQuarter $latestClosedQuarter, array $firmRows, array $studentRows): array
    {
        $blockers = [];

        if ($latestClosedQuarter === null) {
            $blockers[] = 'no_closed_quarter';
        }

        foreach ([...$firmRows, ...$studentRows] as $row) {
            foreach ($row['blockers'] as $blocker) {
                if (! in_array($blocker, $blockers, true)) {
                    $blockers[] = $blocker;
                }
            }
        }

        return $blockers;
    }
}
