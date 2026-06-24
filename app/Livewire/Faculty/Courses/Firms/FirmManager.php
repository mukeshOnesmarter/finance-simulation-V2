<?php

namespace App\Livewire\Faculty\Courses\Firms;

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\ScenarioParameter;
use App\Notifications\CourseDeployedToStudents;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class FirmManager extends Component
{
    public Course $course;

    public string $currentFacultyRole;

    public string $firmName = '';

    /** @var array<int, string> */
    public array $initialMemberEnrollmentIds = [];

    public string $addMemberFirmId = '';

    public string $addMemberEnrollmentId = '';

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
        $this->resetFirmForm();
        $this->resetAddMemberForm();
    }

    public function createFirm(): void
    {
        $this->firmName = trim($this->firmName);
        $this->ensureFirmActionsAllowed('firmName');

        $this->validate([
            'firmName' => ['required', 'string', 'max:255'],
            'initialMemberEnrollmentIds' => ['array'],
            'initialMemberEnrollmentIds.*' => ['string', 'distinct'],
        ]);

        $user = Auth::user();
        $firmName = $this->firmName;
        $selectedEnrollmentIds = array_values(array_unique(array_filter($this->initialMemberEnrollmentIds)));

        DB::transaction(function () use ($user, $firmName, $selectedEnrollmentIds): void {
            if ($this->course->firms()->whereRaw('lower(name) = ?', [mb_strtolower($firmName)])->exists()) {
                throw ValidationException::withMessages([
                    'firmName' => 'A firm with this name already exists for this course.',
                ]);
            }

            $enrollments = $this->validatedInitialMemberEnrollments($selectedEnrollmentIds);
            $firmNumber = ((int) $this->course->firms()->max('firm_number')) + 1;

            $firm = Firm::query()->create([
                'course_id' => $this->course->id,
                'firm_number' => $firmNumber,
                'name' => $firmName,
            ]);

            activity('firm')
                ->performedOn($firm)
                ->causedBy($user)
                ->withProperties([
                    'course_id' => $this->course->id,
                    'firm_id' => $firm->id,
                    'firm_name' => $firm->name,
                    'source' => 'faculty_create',
                ])
                ->log('firm created');

            foreach ($enrollments as $enrollment) {
                $this->assignEnrollmentToFirm($enrollment, $firm, 'initial_assignment', 'firm member added');
            }
        });

        $this->refreshCourseAndForms();
        $this->dispatch('firm-created');
    }

    public function addMember(): void
    {
        $this->ensureFirmActionsAllowed('addMemberEnrollmentId');

        $this->validate([
            'addMemberFirmId' => ['required', 'string'],
            'addMemberEnrollmentId' => ['required', 'string'],
        ]);

        DB::transaction(function (): void {
            $firm = $this->validatedCourseFirm($this->addMemberFirmId);
            $enrollment = $this->validatedAddMemberEnrollment($this->addMemberEnrollmentId);

            $this->assignEnrollmentToFirm($enrollment, $firm, 'manual_add', 'firm member added');
        });

        $this->refreshCourseAndForms();
        $this->dispatch('firm-member-added');
    }

    public function removeMember(int $teamMemberId): void
    {
        $this->ensureFirmActionsAllowed('addMemberEnrollmentId');

        DB::transaction(function () use ($teamMemberId): void {
            $teamMember = FirmTeamMember::query()
                ->with('firm')
                ->whereKey($teamMemberId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($teamMember->firm?->course_id !== $this->course->id || ! $teamMember->active || $teamMember->removed_at !== null) {
                throw ValidationException::withMessages([
                    'addMemberEnrollmentId' => 'Selected firm member cannot be removed from this course.',
                ]);
            }

            $faculty = Auth::user();
            $enrollment = $this->assignedEnrollmentForTeamMember($teamMember);

            if ($enrollment === null) {
                throw ValidationException::withMessages([
                    'addMemberEnrollmentId' => 'Could not find an assigned enrollment for this firm member.',
                ]);
            }

            $teamMember->markRemoved($faculty, 'Faculty removed student from firm');
            $enrollment->markUnassigned($faculty, 'Faculty removed student from firm');

            activity('firm_member')
                ->performedOn($teamMember)
                ->causedBy($faculty)
                ->withProperties([
                    'course_id' => $this->course->id,
                    'firm_id' => $teamMember->firm_id,
                    'enrollment_id' => $enrollment?->id,
                    'user_id' => $teamMember->user_id,
                    'source' => 'manual_remove',
                ])
                ->log('firm member removed');
        });

        $this->refreshCourseAndForms();
        $this->dispatch('firm-member-removed');
    }

    public function deleteEmptyFirm(string $firmId): void
    {
        $this->ensureFirmActionsAllowed('addMemberFirmId');

        DB::transaction(function () use ($firmId): void {
            $firm = $this->validatedCourseFirm($firmId);

            if ($firm->teamMembers()->where('active', true)->whereNull('removed_at')->exists()) {
                throw ValidationException::withMessages([
                    'addMemberFirmId' => 'Only empty firms can be deleted.',
                ]);
            }

            activity('firm')
                ->performedOn($firm)
                ->causedBy(Auth::user())
                ->withProperties([
                    'course_id' => $this->course->id,
                    'firm_id' => $firm->id,
                    'firm_name' => $firm->name,
                    'source' => 'faculty_delete_empty',
                ])
                ->log('deleted_empty_firm');

            $firm->delete();
        });

        $this->refreshCourseAndForms();
        $this->dispatch('empty-firm-deleted');
    }

    public function lockFirms(): void
    {
        DB::transaction(function (): void {
            $course = Course::query()
                ->whereKey($this->course->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($course->state !== CourseState::FACULTY_STUDENTS_INVITED) {
                throw ValidationException::withMessages([
                    'lockFirms' => 'Firms can only be locked while the course is in the student invitation phase.',
                ]);
            }

            $unassignedStudents = $this->unassignedEnrolledStudents();

            if ($unassignedStudents->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'lockFirms' => 'Assign all enrolled students before locking firms: '.$this->formatUnassignedStudents($unassignedStudents),
                ]);
            }

            $course->advanceToFacultyGroupsFormed(Auth::user(), 'Faculty locked firm assignments');
        });

        $this->refreshCourseAndForms();
        $this->dispatch('firms-locked');
    }

    public function deployToStudents(): void
    {
        if ($this->isDeployedToStudents()) {
            $this->refreshCourseAndForms();
            $this->dispatch('course-already-deployed-to-students');

            return;
        }

        DB::transaction(function (): void {
            $course = Course::query()
                ->whereKey($this->course->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($course->state === CourseState::DEPLOYED_TO_STUDENTS) {
                return;
            }

            if ($course->state !== CourseState::FACULTY_GROUPS_FORMED) {
                throw ValidationException::withMessages([
                    'deployToStudents' => 'Course can only be deployed to students after firm assignments are locked.',
                ]);
            }

            $assignedEnrollments = $this->assignedStudentEnrollmentsForDeployment();

            if ($assignedEnrollments->isEmpty()) {
                throw ValidationException::withMessages([
                    'deployToStudents' => 'Assign at least one student to a firm before deploying to students.',
                ]);
            }

            $faculty = Auth::user();
            $batchId = (string) Str::uuid();

            foreach ($assignedEnrollments as $enrollment) {
                $enrollment->user->notify(
                    (new CourseDeployedToStudents($course, $enrollment->assignedFirm, $batchId, $faculty))->afterCommit()
                );
            }

            activity('student_deployment')
                ->performedOn($course)
                ->causedBy($faculty)
                ->withProperties([
                    'course_id' => $course->id,
                    'batch_id' => $batchId,
                    'notified_student_count' => $assignedEnrollments->count(),
                    'source' => 'deploy_to_students',
                ])
                ->log('student deployment notifications dispatched');

            $course->deployed_to_students_at ??= now();
            $course->save();
            $course->advanceToDeployedToStudents($faculty, 'Faculty deployed course to students');
        });

        $this->refreshCourseAndForms();
        $this->dispatch('course-deployed-to-students');
    }

    public function render()
    {
        return view('livewire.faculty.courses.firms.firm-manager', [
            'unassignedEnrollments' => $this->unassignedEnrolledStudents(),
            'firmSizeSettings' => $this->firmSizeSettings(),
            'isLocked' => $this->isLocked(),
            'showPlaceholders' => $this->showPlaceholders(),
            'canCreateFirms' => $this->canCreateFirms(),
            'canLockFirms' => $this->canLockFirms(),
            'canDeployToStudents' => $this->canDeployToStudents(),
            'isDeployedToStudents' => $this->isDeployedToStudents(),
        ]);
    }

    /**
     * @return Collection<int, \App\Models\Enrollment>
     */
    private function unassignedEnrolledStudents(): Collection
    {
        return $this->course->enrollments()
            ->with('user')
            ->where('state', EnrollmentState::ENROLLED->value)
            ->whereNull('assigned_to_firm_id')
            ->latest('registered_at')
            ->latest('created_at')
            ->get();
    }

    /**
     * @param  array<int, string>  $selectedEnrollmentIds
     * @return Collection<int, \App\Models\Enrollment>
     */
    private function validatedInitialMemberEnrollments(array $selectedEnrollmentIds): Collection
    {
        if ($selectedEnrollmentIds === []) {
            return collect();
        }

        $enrollments = Enrollment::query()
            ->with('user')
            ->whereIn('id', $selectedEnrollmentIds)
            ->lockForUpdate()
            ->get();

        if ($enrollments->count() !== count($selectedEnrollmentIds)) {
            throw ValidationException::withMessages([
                'initialMemberEnrollmentIds' => 'Selected enrollments must exist and be available for this course.',
            ]);
        }

        foreach ($enrollments as $enrollment) {
            $this->validateAssignableEnrollment($enrollment, 'initialMemberEnrollmentIds');
        }

        return $enrollments;
    }

    private function validatedAddMemberEnrollment(string $enrollmentId): Enrollment
    {
        $enrollment = Enrollment::query()
            ->with('user')
            ->whereKey($enrollmentId)
            ->lockForUpdate()
            ->first();

        if ($enrollment === null) {
            throw ValidationException::withMessages([
                'addMemberEnrollmentId' => 'Selected enrollment must exist and be available for this course.',
            ]);
        }

        $this->validateAssignableEnrollment($enrollment, 'addMemberEnrollmentId');

        return $enrollment;
    }

    private function validateAssignableEnrollment(Enrollment $enrollment, string $errorKey): void
    {
        if ($enrollment->course_id !== $this->course->id) {
            throw ValidationException::withMessages([
                $errorKey => 'Selected enrollments must belong to this course.',
            ]);
        }

        if ($enrollment->state !== EnrollmentState::ENROLLED || $enrollment->assigned_to_firm_id !== null) {
            throw ValidationException::withMessages([
                $errorKey => 'Selected students must be enrolled and unassigned.',
            ]);
        }

        if ($enrollment->user_id === null || $enrollment->user === null) {
            throw ValidationException::withMessages([
                $errorKey => 'Selected enrollments must be linked to student users.',
            ]);
        }

        if (! $enrollment->user->hasRole(RoleName::STUDENT->value)) {
            throw ValidationException::withMessages([
                $errorKey => 'Selected users must have the student role.',
            ]);
        }
    }

    private function validatedCourseFirm(string $firmId): Firm
    {
        $firm = Firm::query()
            ->whereKey($firmId)
            ->lockForUpdate()
            ->first();

        if ($firm === null || $firm->course_id !== $this->course->id) {
            throw ValidationException::withMessages([
                'addMemberFirmId' => 'Selected firm must belong to this course.',
            ]);
        }

        return $firm;
    }

    private function assignEnrollmentToFirm(Enrollment $enrollment, Firm $firm, string $source, string $description): FirmTeamMember
    {
        $user = Auth::user();

        $teamMember = FirmTeamMember::query()->create([
            'firm_id' => $firm->id,
            'user_id' => $enrollment->user_id,
            'assigned_at' => now(),
            'assigned_by_faculty_id' => $user->id,
            'active' => true,
        ]);

        activity('firm_member')
            ->performedOn($teamMember)
            ->causedBy($user)
            ->withProperties([
                'course_id' => $this->course->id,
                'firm_id' => $firm->id,
                'enrollment_id' => $enrollment->id,
                'user_id' => $enrollment->user_id,
                'source' => $source,
            ])
            ->log($description);

        $enrollment->markAssigned($firm, $user, $source === 'manual_add' ? 'Faculty added student to firm' : 'Initial firm assignment');

        return $teamMember;
    }

    private function assignedEnrollmentForTeamMember(FirmTeamMember $teamMember): ?Enrollment
    {
        return Enrollment::query()
            ->where('course_id', $this->course->id)
            ->where('user_id', $teamMember->user_id)
            ->where('assigned_to_firm_id', $teamMember->firm_id)
            ->where('state', EnrollmentState::ASSIGNED->value)
            ->lockForUpdate()
            ->latest('assigned_at')
            ->latest('updated_at')
            ->first();
    }

    /**
     * @return Collection<int, \App\Models\Enrollment>
     */
    private function assignedStudentEnrollmentsForDeployment(): Collection
    {
        return Enrollment::query()
            ->with(['user', 'assignedFirm.teamMembers.user'])
            ->where('course_id', $this->course->id)
            ->where('state', EnrollmentState::ASSIGNED->value)
            ->whereNotNull('assigned_to_firm_id')
            ->whereNotNull('user_id')
            ->whereHas('user', fn ($query) => $query->role(RoleName::STUDENT->value))
            ->whereHas('assignedFirm', fn ($query) => $query->where('course_id', $this->course->id))
            ->lockForUpdate()
            ->get()
            ->unique('user_id')
            ->values();
    }

    /**
     * @param  Collection<int, \App\Models\Enrollment>  $enrollments
     */
    private function formatUnassignedStudents(Collection $enrollments): string
    {
        return $enrollments
            ->map(function (Enrollment $enrollment): string {
                if ($enrollment->user === null) {
                    return 'Pending student account';
                }

                return trim($enrollment->user->name.' <'.$enrollment->user->email.'>');
            })
            ->implode(', ');
    }

    /**
     * @return array{min: mixed, max: mixed}
     */
    private function firmSizeSettings(): array
    {
        $parameters = $this->course->scenario?->parameters
            ?->whereIn('parameter_key', ['min_firm_size', 'max_firm_size'])
            ->keyBy('parameter_key') ?? collect();

        return [
            'min' => $this->extractParameterValue($parameters->get('min_firm_size')),
            'max' => $this->extractParameterValue($parameters->get('max_firm_size')),
        ];
    }

    private function extractParameterValue(?ScenarioParameter $parameter): mixed
    {
        if ($parameter === null) {
            return null;
        }

        $value = $parameter->parameter_value;

        if (is_array($value) && array_key_exists('value', $value)) {
            return $value['value'];
        }

        return $value;
    }

    private function resetFirmForm(): void
    {
        $this->firmName = $this->suggestedFirmName();
        $this->initialMemberEnrollmentIds = [];
    }

    private function resetAddMemberForm(): void
    {
        $this->addMemberFirmId = '';
        $this->addMemberEnrollmentId = '';
    }

    private function suggestedFirmName(): string
    {
        return 'Firm '.(((int) $this->course->firms()->max('firm_number')) + 1);
    }

    private function ensureFirmActionsAllowed(string $errorKey): void
    {
        if (! $this->canCreateFirms()) {
            throw ValidationException::withMessages([
                $errorKey => 'Firm actions are only available while the course is ready for firm formation.',
            ]);
        }
    }

    private function refreshCourseAndForms(): void
    {
        $this->course = $this->loadCourse($this->course->fresh());
        $this->resetFirmForm();
        $this->resetAddMemberForm();
        $this->resetErrorBag();
    }

    private function canCreateFirms(): bool
    {
        return $this->course->state === CourseState::FACULTY_STUDENTS_INVITED;
    }

    private function canLockFirms(): bool
    {
        return $this->course->state === CourseState::FACULTY_STUDENTS_INVITED;
    }

    private function canDeployToStudents(): bool
    {
        return $this->course->state === CourseState::FACULTY_GROUPS_FORMED;
    }

    private function isDeployedToStudents(): bool
    {
        return in_array($this->course->state, [
            CourseState::DEPLOYED_TO_STUDENTS,
            CourseState::ACTIVE,
            CourseState::COMPLETED,
        ], true);
    }

    private function showPlaceholders(): bool
    {
        return $this->course->state === CourseState::FACULTY_STUDENTS_INVITED;
    }

    private function isLocked(): bool
    {
        return in_array($this->course->state, [
            CourseState::FACULTY_GROUPS_FORMED,
            CourseState::DEPLOYED_TO_STUDENTS,
            CourseState::ACTIVE,
            CourseState::COMPLETED,
        ], true);
    }

    private function loadCourse(Course $course): Course
    {
        return $course->load([
            'institution',
            'scenario.product',
            'scenario.parameters',
            'firms' => fn ($query) => $query->orderBy('firm_number'),
            'firms.teamMembers' => fn ($query) => $query->where('active', true)->whereNull('removed_at'),
            'firms.teamMembers.user',
        ]);
    }
}












