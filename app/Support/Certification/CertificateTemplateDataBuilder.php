<?php

namespace App\Support\Certification;

use App\Models\Certificate;

class CertificateTemplateDataBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(Certificate $certificate): array
    {
        $certificate->loadMissing([
            'course.institution',
            'enrollment',
            'user',
            'firm',
            'courseQuarter',
            'issuedBy',
            'revokedBy',
        ]);

        return [
            'certificate' => [
                'id' => (string) $certificate->id,
                'certificate_number' => (string) $certificate->certificate_number,
                'status' => (string) $certificate->status,
                'issued_at' => $certificate->issued_at?->toDateTimeString(),
                'issued_date_display' => $certificate->issued_at?->format('M j, Y'),
                'revoked_at' => $certificate->revoked_at?->toDateTimeString(),
                'revoked_date_display' => $certificate->revoked_at?->format('M j, Y'),
                'revocation_reason' => $certificate->revocation_reason,
            ],
            'student' => [
                'id' => (string) $certificate->user?->id,
                'name' => (string) $certificate->user?->name,
                'email' => (string) $certificate->user?->email,
            ],
            'course' => [
                'id' => (string) $certificate->course?->id,
                'name' => (string) $certificate->course?->name,
                'session_code' => $certificate->course?->session_code,
            ],
            'institution' => [
                'id' => $certificate->course?->institution?->id,
                'name' => $certificate->course?->institution?->name,
            ],
            'firm' => [
                'id' => $certificate->firm?->id,
                'name' => $certificate->firm?->name,
            ],
            'quarter' => [
                'id' => $certificate->courseQuarter?->id,
                'quarter_number' => $certificate->courseQuarter?->quarter_number,
            ],
            'issuer' => [
                'id' => $certificate->issuedBy?->id,
                'name' => $certificate->issuedBy?->name,
                'email' => $certificate->issuedBy?->email,
            ],
            'revoked_by' => [
                'id' => $certificate->revokedBy?->id,
                'name' => $certificate->revokedBy?->name,
                'email' => $certificate->revokedBy?->email,
            ],
            'program' => [
                'title' => 'FLEXEE Corporate Finance Manufacturing Simulation',
                'completion_text' => 'has successfully completed the FLEXEE Corporate Finance Manufacturing simulation.',
            ],
            'verification' => [
                'public_verification_enabled' => false,
                'verification_url' => null,
            ],
        ];
    }
}

