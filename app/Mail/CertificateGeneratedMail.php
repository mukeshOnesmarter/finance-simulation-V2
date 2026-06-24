<?php

namespace App\Mail;

use App\Models\Certificate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CertificateGeneratedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $templateData
     */
    public function __construct(
        public readonly Certificate $certificate,
        public readonly array $templateData,
        private readonly string $pdfPath,
        private readonly ?string $pdfDisk = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your FLEXEE Corporate Finance certificate is ready',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.certificates.generated',
            with: [
                'data' => $this->templateData,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromStorageDisk($this->certificateDisk(), $this->pdfPath)
                ->as($this->filename())
                ->withMime('application/pdf'),
        ];
    }

    private function filename(): string
    {
        $safeNumber = preg_replace('/[^A-Za-z0-9_-]+/', '-', $this->certificate->certificate_number);
        $safeNumber = trim((string) $safeNumber, '-');

        return 'certificate-'.($safeNumber !== '' ? $safeNumber : $this->certificate->id).'.pdf';
    }

    private function certificateDisk(): string
    {
        if (is_string($this->pdfDisk) && trim($this->pdfDisk) !== '') {
            return $this->pdfDisk;
        }

        $disk = config('certificates.disk', 'local');

        return is_string($disk) && trim($disk) !== '' ? $disk : 'local';
    }
}
