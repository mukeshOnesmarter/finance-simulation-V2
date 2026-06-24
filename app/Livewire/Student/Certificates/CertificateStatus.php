<?php

namespace App\Livewire\Student\Certificates;

use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\Certificate;
use App\Models\Enrollment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CertificateStatus extends Component
{
    public Enrollment $enrollment;

    public ?Certificate $certificate = null;

    public bool $canDownloadCertificate = false;

    public function mount(): void
    {
        $user = Auth::user();

        abort_unless($user?->hasRole(RoleName::STUDENT->value), 403);

        $enrollment = $user->enrollments()
            ->whereIn('state', [EnrollmentState::ASSIGNED->value, EnrollmentState::ACTIVE->value])
            ->with([
                'course',
                'assignedFirm',
                'certificate.course',
                'certificate.firm',
                'certificate.courseQuarter',
                'certificate.issuedBy',
            ])
            ->latest('assigned_at')
            ->latest('updated_at')
            ->first();

        abort_if($enrollment === null, 403);

        $this->enrollment = $enrollment;
        $this->certificate = $enrollment->certificate;
        $this->canDownloadCertificate = $this->certificateCanBeDownloaded($this->certificate);
    }

    public function render()
    {
        return view('livewire.student.certificates.certificate-status');
    }

    private function certificateCanBeDownloaded(?Certificate $certificate): bool
    {
        if ($certificate === null || $certificate->status !== Certificate::STATUS_GENERATED) {
            return false;
        }

        $path = data_get($certificate->metadata, 'pdf_path');

        return is_string($path)
            && $path !== ''
            && Storage::disk($this->certificateDisk())->exists($path);
    }

    private function certificateDisk(): string
    {
        $disk = config('certificates.disk', 'local');

        return is_string($disk) && trim($disk) !== '' ? $disk : 'local';
    }
}
