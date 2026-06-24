<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\PermissionName;
use App\Models\Certificate;
use App\Models\Course;
use App\Support\Certification\CertificateRevoker;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class CertificateManagement extends Component
{
    public Course $course;

    public string $currentFacultyRole;

    public ?string $revocationReason = null;

    public ?string $revokingCertificateId = null;

    public ?string $revocationMessage = null;

    public function mount(Course $course): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->currentFacultyRole = $assignment->role;
        $this->course = $course->load(['institution']);
    }

    public function render()
    {
        $certificates = $this->course->certificates()
            ->with([
                'user',
                'enrollment',
                'firm',
                'courseQuarter',
                'issuedBy',
                'revokedBy',
            ])
            ->orderByDesc('issued_at')
            ->orderBy('certificate_number')
            ->get();

        return view('livewire.faculty.courses.certificate-management', [
            'certificates' => $certificates,
            'statusCounts' => [
                Certificate::STATUS_ISSUED_PENDING_GENERATION => $certificates->where('status', Certificate::STATUS_ISSUED_PENDING_GENERATION)->count(),
                Certificate::STATUS_GENERATED => $certificates->where('status', Certificate::STATUS_GENERATED)->count(),
                Certificate::STATUS_REVOKED => $certificates->where('status', Certificate::STATUS_REVOKED)->count(),
            ],
        ]);
    }

    public function beginRevocation(string $certificateId): void
    {
        $certificate = $this->course->certificates()
            ->whereKey($certificateId)
            ->with(['user'])
            ->first();

        abort_if($certificate === null, 403);

        if ($certificate->status === Certificate::STATUS_REVOKED) {
            $this->revocationMessage = 'This certificate has already been revoked.';

            return;
        }

        $this->resetValidation();
        $this->revocationReason = null;
        $this->revokingCertificateId = $certificate->id;
        $this->revocationMessage = null;
    }

    public function cancelRevocation(): void
    {
        $this->resetValidation();
        $this->revocationReason = null;
        $this->revokingCertificateId = null;
    }

    public function revokeCertificate(CertificateRevoker $revoker): void
    {
        $this->validate([
            'revocationReason' => ['required', 'string', 'max:1000'],
        ]);

        $certificate = $this->course->certificates()
            ->whereKey($this->revokingCertificateId)
            ->first();

        abort_if($certificate === null, 403);

        $result = $revoker->revoke($certificate, Auth::user(), $this->revocationReason ?? '');

        $this->revocationMessage = $result['already_revoked']
            ? 'This certificate has already been revoked.'
            : 'Certificate revoked successfully.';

        $this->cancelRevocation();
    }

    public function getRevokingCertificateProperty(): ?Certificate
    {
        if ($this->revokingCertificateId === null) {
            return null;
        }

        return $this->course->certificates()
            ->with(['user'])
            ->whereKey($this->revokingCertificateId)
            ->first();
    }
}
