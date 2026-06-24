<?php

namespace App\Support\Certification;

use App\Models\Certificate;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Support\Facades\Storage;

class CertificatePdfGenerator
{
    public function __construct(
        private readonly CertificateTemplateDataBuilder $templateDataBuilder,
    ) {
    }

    /**
     * @return array{generated: bool, path: string, certificate: Certificate}
     */
    public function generate(Certificate $certificate, User $generatedBy): array
    {
        if ($certificate->status === Certificate::STATUS_REVOKED) {
            throw new DomainException('Revoked certificates cannot be generated.');
        }

        $path = $this->pathFor($certificate);
        $data = $this->templateDataBuilder->build($certificate);

        $pdf = Pdf::loadView('certificates.pdf', [
            'data' => $data,
        ])->setPaper('letter', 'landscape');

        Storage::disk($this->disk())->put($path, $pdf->output());

        $metadata = $certificate->metadata ?? [];
        $metadata['pdf_path'] = $path;
        $metadata['pdf_generated_at'] = now()->toDateTimeString();
        $metadata['pdf_generated_by_user_id'] = $generatedBy->id;

        $certificate->forceFill([
            'status' => Certificate::STATUS_GENERATED,
            'metadata' => $metadata,
        ])->save();

        $this->logGenerated($certificate->fresh(), $generatedBy, $path);

        return [
            'generated' => true,
            'path' => $path,
            'certificate' => $certificate->fresh(),
        ];
    }

    private function pathFor(Certificate $certificate): string
    {
        return $this->pathPrefix().'/'.$certificate->id.'/certificate.pdf';
    }

    private function disk(): string
    {
        $disk = config('certificates.disk', 'local');

        return is_string($disk) && trim($disk) !== '' ? $disk : 'local';
    }

    private function pathPrefix(): string
    {
        $prefix = config('certificates.path_prefix', 'certificates');

        if (! is_string($prefix) || trim($prefix, " \t\n\r\0\x0B/") === '') {
            return 'certificates';
        }

        return trim($prefix, " \t\n\r\0\x0B/");
    }

    private function logGenerated(Certificate $certificate, User $generatedBy, string $path): void
    {
        activity('certificate')
            ->event('certificate_pdf_generated')
            ->performedOn($certificate)
            ->causedBy($generatedBy)
            ->withProperties([
                'certificate_id' => $certificate->id,
                'certificate_number' => $certificate->certificate_number,
                'course_id' => $certificate->course_id,
                'user_id' => $certificate->user_id,
                'pdf_path' => $path,
                'pdf_generated_by_user_id' => $generatedBy->id,
                'source' => 'faculty_certificate_preview',
            ])
            ->log('certificate_pdf_generated');
    }
}
