<?php

namespace App\Livewire\Public;

use App\Models\Certificate;
use App\Support\Certification\PublicCertificateVerificationDataBuilder;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class CertificateVerification extends Component
{
    public string $certificateNumber = '';

    /** @var array<string, mixed>|null */
    public ?array $verificationResult = null;

    public function verify(PublicCertificateVerificationDataBuilder $builder): void
    {
        $validated = $this->validate([
            'certificateNumber' => ['required', 'string', 'max:255'],
        ]);

        $certificateNumber = trim($validated['certificateNumber']);
        $this->certificateNumber = $certificateNumber;

        $certificate = Certificate::query()
            ->where('certificate_number', $certificateNumber)
            ->first();

        $this->verificationResult = $builder->build($certificate, $certificateNumber);
    }

    public function render()
    {
        return view('livewire.public.certificate-verification');
    }
}
