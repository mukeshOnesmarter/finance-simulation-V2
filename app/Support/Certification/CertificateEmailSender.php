<?php

namespace App\Support\Certification;

use App\Mail\CertificateGeneratedMail;
use App\Models\Certificate;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class CertificateEmailSender
{
    public function __construct(
        private readonly CertificateTemplateDataBuilder $templateDataBuilder,
    ) {
    }

    /**
     * @return array{sent: bool, recipient: string, certificate: Certificate}
     */
    public function send(Certificate $certificate, User $sentBy): array
    {
        $certificate->loadMissing(['user']);

        if ($certificate->status === Certificate::STATUS_REVOKED) {
            throw new DomainException('Revoked certificates cannot be emailed.');
        }

        if ($certificate->status !== Certificate::STATUS_GENERATED) {
            throw new DomainException('Only generated certificates can be emailed.');
        }

        $pdfPath = data_get($certificate->metadata, 'pdf_path');

        $disk = $this->certificateDisk();

        if (! is_string($pdfPath) || $pdfPath === '' || ! Storage::disk($disk)->exists($pdfPath)) {
            throw new DomainException('Generated certificate PDF file is missing.');
        }

        $recipient = $certificate->user?->email;

        if (! is_string($recipient) || trim($recipient) === '') {
            throw new DomainException('Certificate recipient email is missing.');
        }

        $templateData = $this->templateDataBuilder->build($certificate);

        Mail::to($recipient)->send(new CertificateGeneratedMail($certificate, $templateData, $pdfPath, $disk));

        $metadata = $certificate->metadata ?? [];
        $metadata['email_sent_at'] = now()->toDateTimeString();
        $metadata['email_sent_by_user_id'] = $sentBy->id;
        $metadata['email_sent_to'] = $recipient;

        $certificate->forceFill([
            'metadata' => $metadata,
        ])->save();

        $this->logSent($certificate->fresh(), $sentBy, $recipient);

        return [
            'sent' => true,
            'recipient' => $recipient,
            'certificate' => $certificate->fresh(),
        ];
    }

    private function certificateDisk(): string
    {
        $disk = config('certificates.disk', 'local');

        return is_string($disk) && trim($disk) !== '' ? $disk : 'local';
    }

    private function logSent(Certificate $certificate, User $sentBy, string $recipient): void
    {
        activity('certificate')
            ->event('certificate_email_sent')
            ->performedOn($certificate)
            ->causedBy($sentBy)
            ->withProperties([
                'certificate_id' => $certificate->id,
                'certificate_number' => $certificate->certificate_number,
                'course_id' => $certificate->course_id,
                'user_id' => $certificate->user_id,
                'email_sent_to' => $recipient,
                'email_sent_by_user_id' => $sentBy->id,
                'source' => 'faculty_certificate_preview',
            ])
            ->log('certificate_email_sent');
    }
}
