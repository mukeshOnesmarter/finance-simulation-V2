<?php

namespace App\Support\Certification;

use App\Models\Certificate;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CertificateRevoker
{
    /**
     * @return array{revoked: bool, already_revoked: bool, certificate: Certificate}
     */
    public function revoke(Certificate $certificate, User $revokedBy, string $reason): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'revocationReason' => 'A revocation reason is required.',
            ]);
        }

        if (mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'revocationReason' => 'The revocation reason may not be greater than 1000 characters.',
            ]);
        }

        $course = $certificate->course;

        if ($course === null || $course->facultyAssignments()
            ->where('user_id', $revokedBy->id)
            ->doesntExist()) {
            throw new AuthorizationException('You are not authorized to revoke this certificate.');
        }

        return DB::transaction(function () use ($certificate, $revokedBy, $reason): array {
            /** @var Certificate $lockedCertificate */
            $lockedCertificate = Certificate::query()
                ->whereKey($certificate->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCertificate->status === Certificate::STATUS_REVOKED) {
                return [
                    'revoked' => false,
                    'already_revoked' => true,
                    'certificate' => $lockedCertificate->fresh(),
                ];
            }

            $lockedCertificate->forceFill([
                'status' => Certificate::STATUS_REVOKED,
                'revoked_at' => now(),
                'revoked_by_user_id' => $revokedBy->id,
                'revocation_reason' => $reason,
            ])->save();

            $this->logRevoked($lockedCertificate->fresh(), $revokedBy, $reason);

            return [
                'revoked' => true,
                'already_revoked' => false,
                'certificate' => $lockedCertificate->fresh(),
            ];
        });
    }

    private function logRevoked(Certificate $certificate, User $revokedBy, string $reason): void
    {
        activity('certificate')
            ->event('certificate_revoked')
            ->performedOn($certificate)
            ->causedBy($revokedBy)
            ->withProperties([
                'certificate_id' => $certificate->id,
                'certificate_number' => $certificate->certificate_number,
                'course_id' => $certificate->course_id,
                'user_id' => $certificate->user_id,
                'revoked_by_user_id' => $revokedBy->id,
                'revocation_reason' => $reason,
                'source' => 'faculty_certificate_management',
            ])
            ->log('certificate_revoked');
    }
}
