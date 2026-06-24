<?php

namespace App\Http\Controllers\Student;

use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Enrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificateDownloadController extends Controller
{
    public function __invoke(Request $request): RedirectResponse|StreamedResponse
    {
        $user = $request->user();

        abort_unless($user?->hasRole(RoleName::STUDENT->value), 403);

        $enrollment = $user->enrollments()
            ->whereIn('state', [EnrollmentState::ASSIGNED->value, EnrollmentState::ACTIVE->value])
            ->with(['certificate'])
            ->latest('assigned_at')
            ->latest('updated_at')
            ->first();

        abort_if($enrollment === null, 403);

        $certificate = $enrollment->certificate;

        if ($certificate === null) {
            return $this->statusRedirect('No certificate record is available yet.');
        }

        if ($certificate->status === Certificate::STATUS_REVOKED) {
            return $this->statusRedirect('Revoked certificates cannot be downloaded.');
        }

        if ($certificate->status !== Certificate::STATUS_GENERATED) {
            return $this->statusRedirect('Certificate PDF is not available yet.');
        }

        $path = data_get($certificate->metadata, 'pdf_path');

        if (! is_string($path) || $path === '') {
            return $this->statusRedirect('Certificate PDF is not available yet.');
        }

        if (! Storage::disk($this->certificateDisk())->exists($path)) {
            return $this->statusRedirect('Certificate PDF file is not available yet.');
        }

        return Storage::disk($this->certificateDisk())->download($path, $this->filenameFor($certificate));
    }

    private function statusRedirect(string $message): RedirectResponse
    {
        return redirect()
            ->route('student.certificate.status')
            ->with('certificate_download_message', $message);
    }

    private function filenameFor(Certificate $certificate): string
    {
        $safeNumber = preg_replace('/[^A-Za-z0-9_-]+/', '-', $certificate->certificate_number);
        $safeNumber = trim((string) $safeNumber, '-');

        return 'certificate-'.($safeNumber !== '' ? $safeNumber : $certificate->id).'.pdf';
    }

    private function certificateDisk(): string
    {
        $disk = config('certificates.disk', 'local');

        return is_string($disk) && trim($disk) !== '' ? $disk : 'local';
    }
}
