<?php

namespace App\Support\Certification;

use App\Models\Certificate;

class PublicCertificateVerificationDataBuilder
{
    private const PROGRAM_TITLE = 'FLEXEE Corporate Finance Manufacturing Simulation';

    /**
     * @return array{
     *     status: string,
     *     certificate_number: string|null,
     *     certificate_status: string|null,
     *     issued_date_display: string|null,
     *     revoked_date_display: string|null,
     *     program_title: string,
     *     student_display_name: string|null,
     *     course_display_name: string|null
     * }
     */
    public function build(?Certificate $certificate, ?string $searchedCertificateNumber = null): array
    {
        if ($certificate === null) {
            return [
                'status' => 'not_found',
                'certificate_number' => $searchedCertificateNumber,
                'certificate_status' => null,
                'issued_date_display' => null,
                'revoked_date_display' => null,
                'program_title' => self::PROGRAM_TITLE,
                'student_display_name' => null,
                'course_display_name' => null,
            ];
        }

        $certificate->loadMissing(['user', 'course']);

        return [
            'status' => $certificate->status === Certificate::STATUS_REVOKED ? 'revoked' : 'valid',
            'certificate_number' => $certificate->certificate_number,
            'certificate_status' => $certificate->status,
            'issued_date_display' => $certificate->issued_at?->format('M j, Y'),
            'revoked_date_display' => $certificate->revoked_at?->format('M j, Y'),
            'program_title' => self::PROGRAM_TITLE,
            'student_display_name' => $certificate->user?->name,
            'course_display_name' => $certificate->course?->name,
        ];
    }
}
