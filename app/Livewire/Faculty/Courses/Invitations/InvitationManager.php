<?php

namespace App\Livewire\Faculty\Courses\Invitations;

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\PermissionName;
use App\Mail\StudentInvitation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invitation;
use App\Services\Faculty\StudentInvitationCsvImporter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.faculty')]
class InvitationManager extends Component
{
    use WithFileUploads, WithPagination;

    public Course $course;

    public string $currentFacultyRole;

    public string $email = '';

    public ?TemporaryUploadedFile $csvFile = null;

    /** @var array{created:int, skipped:int, errors:int, messages:array<int, array{type:string, row_number:int|null, message:string, email?:string}>}|null */
    public ?array $importResult = null;

    public function mount(Course $course): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->currentFacultyRole = $assignment->role;
        $this->course = $course->load(['institution', 'scenario']);
    }

    public function sendInvitation(): void
    {
        $this->email = Str::lower(trim($this->email));

        $this->validate([
            'email' => ['required', 'email'],
        ]);

        $user = Auth::user();
        $email = $this->email;

        if (! $this->courseAcceptsInvitations()) {
            throw ValidationException::withMessages([
                'email' => 'This course is not ready for student invitations yet.',
            ]);
        }

        $duplicateExists = $this->course->invitations()
            ->whereRaw('lower(email) = ?', [$email])
            ->active()
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'email' => 'An active invitation already exists for this email address.',
            ]);
        }

        $invitation = DB::transaction(function () use ($email, $user): Invitation {
            $invitation = Invitation::query()->create([
                'course_id' => $this->course->id,
                'email' => $email,
                'token' => Str::random(40),
                'expires_at' => now()->addDays(7),
                'sent_at' => now(),
                'sent_by_faculty_id' => $user->id,
            ]);

            // Enrollment is intentionally created in INVITED state with user_id null and linked to this invitation for registration.
            Enrollment::query()->create([
                'course_id' => $this->course->id,
                'user_id' => null,
                'invitation_id' => $invitation->id,
                'state' => EnrollmentState::INVITED,
                'invited_at' => now(),
                'invited_by_faculty_id' => $user->id,
            ]);

            activity('invitation')
                ->performedOn($invitation)
                ->causedBy($user)
                ->withProperties([
                    'course_id' => $this->course->id,
                    'email' => $email,
                    'source' => 'single_send',
                ])
                ->log('invitation sent');

            Mail::to($email)->queue((new StudentInvitation($invitation))->afterCommit());

            return $invitation;
        });
        if ($this->course->state === CourseState::DEPLOYED_TO_FACULTY) {
            $this->course->advanceToFacultyStudentsInvited($user, 'First student invitation sent');
        }

        $this->course->refresh();
        $this->email = '';
        $this->resetPage();
        $this->dispatch('invitation-sent');
    }


    public function resendExpiredInvitation(int $invitationId): void
    {
        $user = Auth::user();

        $oldInvitation = $this->course->invitations()
            ->whereKey($invitationId)
            ->firstOrFail();

        if ($this->invitationStatus($oldInvitation) !== 'expired') {
            throw ValidationException::withMessages([
                'email' => 'Only expired invitations can be resent.',
            ]);
        }

        $newInvitation = Invitation::query()->create([
            'course_id' => $this->course->id,
            'email' => $oldInvitation->email,
            'token' => Str::random(40),
            'expires_at' => now()->addDays(7),
            'sent_at' => now(),
            'sent_by_faculty_id' => $user->id,
        ]);

        $oldInvitation->forceFill([
            'superseded_at' => now(),
            'superseded_by_invitation_id' => $newInvitation->id,
        ])->save();

        Mail::to($newInvitation->email)->queue(new StudentInvitation($newInvitation));

        activity('invitation')
            ->performedOn($newInvitation)
            ->causedBy($user)
            ->withProperties([
                'old_invitation_id' => $oldInvitation->id,
                'new_invitation_id' => $newInvitation->id,
                'course_id' => $this->course->id,
                'email' => $newInvitation->email,
                'source' => 'resend_expired',
            ])
            ->log('invitation resent');

        // Resend intentionally reuses the pending enrollment created by the original invitation/import flow.
        // Task 48 links that pending enrollment to the registering student; do not create a duplicate here.
        $this->course->refresh();
        $this->resetPage();
        $this->dispatch('invitation-resent');
    }

    public function importCsv(StudentInvitationCsvImporter $importer): void
    {
        $this->validate([
            'csvFile' => ['required', 'file', 'mimes:csv,txt', 'max:1024'],
        ]);

        if (! $this->courseAcceptsInvitations()) {
            throw ValidationException::withMessages([
                'csvFile' => 'This course is not ready for student invitations yet.',
            ]);
        }

        $contents = file_get_contents($this->csvFile->getRealPath());

        if ($contents === false) {
            throw ValidationException::withMessages([
                'csvFile' => 'Unable to read the uploaded CSV file.',
            ]);
        }

        $this->importResult = $importer->import($this->course, Auth::user(), $contents);
        $this->course->refresh();
        $this->csvFile = null;
        $this->resetPage();
    }

    public function render()
    {
        return view('livewire.faculty.courses.invitations.invitation-manager', [
            'invitations' => $this->course->invitations()
                ->with('sentByFaculty')
                ->latest('created_at')
                ->paginate(25),
            'enrollmentCounts' => $this->enrollmentCounts(),
            'recentActivities' => $this->recentActivities(),
        ]);
    }

    public function invitationStatus(Invitation $invitation): string
    {
        if ($invitation->used_at !== null) {
            return 'accepted';
        }

        if ($invitation->superseded_at !== null) {
            return 'superseded';
        }

        if ($invitation->expires_at->isPast()) {
            return 'expired';
        }

        return 'pending';
    }


    private function recentActivities()
    {
        $invitationIds = $this->course->invitations()->pluck('id')->map(fn ($id) => (string) $id);
        $enrollmentIds = $this->course->enrollments()->pluck('id')->map(fn ($id) => (string) $id);

        return Activity::query()
            ->where(function ($query) use ($invitationIds, $enrollmentIds) {
                $query->where(function ($query) use ($invitationIds) {
                    $query->where('subject_type', Invitation::class)
                        ->whereIn('subject_id', $invitationIds);
                })->orWhere(function ($query) use ($enrollmentIds) {
                    $query->where('subject_type', Enrollment::class)
                        ->whereIn('subject_id', $enrollmentIds);
                });
            })
            ->with('causer')
            ->latest('created_at')
            ->take(10)
            ->get();
    }

    private function courseAcceptsInvitations(): bool
    {
        return in_array($this->course->state, [
            CourseState::DEPLOYED_TO_FACULTY,
            CourseState::FACULTY_STUDENTS_INVITED,
            CourseState::FACULTY_GROUPS_FORMED,
            CourseState::DEPLOYED_TO_STUDENTS,
            CourseState::ACTIVE,
            CourseState::COMPLETED,
        ], true);
    }

    /**
     * @return array<string, int>
     */
    private function enrollmentCounts(): array
    {
        $counts = $this->course->enrollments()
            ->selectRaw('state, count(*) as aggregate')
            ->groupBy('state')
            ->pluck('aggregate', 'state');

        return [
            EnrollmentState::INVITED->value => (int) ($counts[EnrollmentState::INVITED->value] ?? 0),
            EnrollmentState::ENROLLED->value => (int) ($counts[EnrollmentState::ENROLLED->value] ?? 0),
            EnrollmentState::ASSIGNED->value => (int) ($counts[EnrollmentState::ASSIGNED->value] ?? 0),
            EnrollmentState::ACTIVE->value => (int) ($counts[EnrollmentState::ACTIVE->value] ?? 0),
        ];
    }
}
