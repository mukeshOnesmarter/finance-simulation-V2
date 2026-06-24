<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\PermissionName;
use App\Models\Certificate;
use App\Models\Course;
use App\Support\Certification\CertificateEmailSender;
use App\Support\Certification\CertificatePdfGenerator;
use App\Support\Certification\CertificateTemplateDataBuilder;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class CertificatePreview extends Component
{
    public Course $course;

    public Certificate $certificate;

    public string $currentFacultyRole;

    /** @var array<string, mixed> */
    public array $templateData = [];

    public ?string $pdfGenerationMessage = null;

    public ?string $pdfGenerationError = null;

    public ?string $emailMessage = null;

    public ?string $emailError = null;

    public function mount(Course $course, Certificate $certificate, CertificateTemplateDataBuilder $builder): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);
        abort_unless($certificate->course_id === $course->id, 403);

        $this->currentFacultyRole = $assignment->role;
        $this->course = $course->load(['institution']);
        $this->certificate = $certificate;
        $this->templateData = $builder->build($certificate);
    }

    public function generatePdf(CertificatePdfGenerator $generator, CertificateTemplateDataBuilder $builder): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $this->pdfGenerationMessage = null;
        $this->pdfGenerationError = null;

        $certificate = $this->course->certificates()
            ->whereKey($this->certificate->id)
            ->first();

        abort_if($certificate === null, 403);

        try {
            $result = $generator->generate($certificate, $user);
        } catch (DomainException $exception) {
            $this->pdfGenerationError = $exception->getMessage();

            return;
        }

        $this->certificate = $result['certificate'];
        $this->templateData = $builder->build($this->certificate);
        $this->pdfGenerationMessage = 'Certificate PDF generated.';
    }

    public function sendEmail(CertificateEmailSender $sender, CertificateTemplateDataBuilder $builder): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $this->emailMessage = null;
        $this->emailError = null;

        $certificate = $this->course->certificates()
            ->whereKey($this->certificate->id)
            ->first();

        abort_if($certificate === null, 403);

        try {
            $result = $sender->send($certificate, $user);
        } catch (DomainException $exception) {
            $this->emailError = $exception->getMessage();

            return;
        }

        $this->certificate = $result['certificate'];
        $this->templateData = $builder->build($this->certificate);
        $this->emailMessage = 'Certificate email sent.';
    }

    public function render()
    {
        return view('livewire.faculty.courses.certificate-preview', [
            'data' => $this->templateData,
            'canEmailCertificate' => $this->certificateCanBeEmailed(),
            'generatedPdfFileMissing' => $this->generatedPdfFileIsMissing(),
        ]);
    }

    private function certificateCanBeEmailed(): bool
    {
        if ($this->certificate->status !== Certificate::STATUS_GENERATED) {
            return false;
        }

        $pdfPath = data_get($this->certificate->metadata, 'pdf_path');

        return is_string($pdfPath)
            && $pdfPath !== ''
            && Storage::disk($this->certificateDisk())->exists($pdfPath);
    }

    private function generatedPdfFileIsMissing(): bool
    {
        if ($this->certificate->status !== Certificate::STATUS_GENERATED) {
            return false;
        }

        $pdfPath = data_get($this->certificate->metadata, 'pdf_path');

        return ! is_string($pdfPath)
            || $pdfPath === ''
            || ! Storage::disk($this->certificateDisk())->exists($pdfPath);
    }

    private function certificateDisk(): string
    {
        $disk = config('certificates.disk', 'local');

        return is_string($disk) && trim($disk) !== '' ? $disk : 'local';
    }
}
