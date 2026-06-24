<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\PermissionName;
use App\Models\Certificate;
use App\Models\Course;
use App\Support\Certification\CertificateIssuer;
use App\Support\Certification\CertificationReadinessEvaluator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class CertificationReadiness extends Component
{
    public Course $course;

    public string $currentFacultyRole;

    public ?string $issuanceMessage = null;

    public function mount(Course $course): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->currentFacultyRole = $assignment->role;
        $this->course = $course->load(['institution', 'scenario.product', 'facultyAssignments.user']);
    }

    public function render(CertificationReadinessEvaluator $evaluator)
    {
        $readiness = $evaluator->evaluate($this->course);

        return view('livewire.faculty.courses.certification-readiness', [
            'readiness' => $readiness,
            'certificateCount' => $this->course->certificates()->count(),
            'readyCertificateCount' => Certificate::query()
                ->whereIn('enrollment_id', collect($readiness['students'])
                    ->where('ready', true)
                    ->pluck('enrollment_id')
                    ->all())
                ->count(),
        ]);
    }

    public function issueCertificates(CertificateIssuer $issuer, CertificationReadinessEvaluator $evaluator): void
    {
        $this->authorizeAssignedFaculty();

        $readiness = $evaluator->evaluate($this->course);
        $readyCount = collect($readiness['students'])->where('ready', true)->count();

        if ($readyCount === 0) {
            $this->issuanceMessage = 'No ready students are available for certificate issuance.';

            return;
        }

        $result = $issuer->issue($this->course, Auth::user());

        $this->issuanceMessage = match (true) {
            $result['issued_count'] > 0 => "Issued {$result['issued_count']} certificate record(s).",
            $result['already_issued_count'] >= $readyCount => 'All ready students already have certificate records.',
            default => 'No certificate records were issued.',
        };
    }

    public function blockerLabel(string $blocker): string
    {
        return match ($blocker) {
            'no_closed_quarter' => 'No closed quarter exists yet.',
            'missing_engine_result' => 'Engine result is missing for the latest closed quarter.',
            'no_assigned_firm' => 'Student is not assigned to a firm.',
            'no_active_firm_members' => 'Firm has no active members.',
            'enrollment_not_assigned_or_active' => 'Enrollment is not assigned or active.',
            default => ucfirst(str_replace('_', ' ', $blocker)).'.',
        };
    }

    private function authorizeAssignedFaculty(): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        abort_if($this->course->facultyAssignments()
            ->where('user_id', $user->id)
            ->doesntExist(), 403);
    }
}
