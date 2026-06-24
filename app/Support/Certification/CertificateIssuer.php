<?php

namespace App\Support\Certification;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CertificateIssuer
{
    public function __construct(
        private readonly CertificationReadinessEvaluator $readinessEvaluator,
    ) {}

    /**
     * @return array{
     *     issued_count: int,
     *     skipped_count: int,
     *     already_issued_count: int,
     *     certificates: Collection<int, Certificate>,
     *     skipped: array<int, array{enrollment_id: string, blockers: array<int, string>}>
     * }
     */
    public function issue(Course $course, User $issuedBy): array
    {
        return DB::transaction(function () use ($course, $issuedBy): array {
            $readiness = $this->readinessEvaluator->evaluate($course);
            $latestClosedQuarter = $readiness['latest_closed_quarter'];
            $studentRows = collect($readiness['students']);
            $readyEnrollmentIds = $studentRows
                ->where('ready', true)
                ->pluck('enrollment_id')
                ->all();

            $enrollments = Enrollment::query()
                ->with(['assignedFirm', 'user'])
                ->whereIn('id', $readyEnrollmentIds)
                ->get()
                ->keyBy('id');

            $issuedCount = 0;
            $alreadyIssuedCount = 0;
            $certificates = collect();

            foreach ($readyEnrollmentIds as $enrollmentId) {
                /** @var Enrollment|null $enrollment */
                $enrollment = $enrollments->get($enrollmentId);

                if ($enrollment === null) {
                    continue;
                }

                $certificate = Certificate::query()->firstOrCreate(
                    ['enrollment_id' => $enrollment->id],
                    [
                        'certificate_number' => $this->generateCertificateNumber($course, $enrollment),
                        'course_id' => $course->id,
                        'user_id' => $enrollment->user_id,
                        'firm_id' => $enrollment->assigned_to_firm_id,
                        'course_quarter_id' => $latestClosedQuarter?->id,
                        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
                        'issued_at' => now(),
                        'issued_by_user_id' => $issuedBy->id,
                        'metadata' => [
                            'source' => 'faculty_certification_readiness',
                            'course_name' => $course->name,
                            'firm_name' => $enrollment->assignedFirm?->name,
                            'quarter_number' => $latestClosedQuarter?->quarter_number,
                        ],
                    ],
                );

                if ($certificate->wasRecentlyCreated) {
                    $issuedCount++;
                    $this->logIssued($certificate, $issuedBy);
                } else {
                    $alreadyIssuedCount++;
                }

                $certificates->push($certificate);
            }

            $skipped = $studentRows
                ->where('ready', false)
                ->map(fn (array $student): array => [
                    'enrollment_id' => $student['enrollment_id'],
                    'blockers' => $student['blockers'],
                ])
                ->values()
                ->all();

            return [
                'issued_count' => $issuedCount,
                'skipped_count' => count($skipped),
                'already_issued_count' => $alreadyIssuedCount,
                'certificates' => $certificates,
                'skipped' => $skipped,
            ];
        });
    }

    private function generateCertificateNumber(Course $course, Enrollment $enrollment): string
    {
        return 'FLEXEE-CF-'
            .Str::upper(Str::substr((string) $course->id, 0, 8))
            .'-'
            .Str::upper((string) $enrollment->id);
    }

    private function logIssued(Certificate $certificate, User $issuedBy): void
    {
        activity('certificate')
            ->event('certificate_issued')
            ->performedOn($certificate)
            ->causedBy($issuedBy)
            ->withProperties([
                'certificate_id' => $certificate->id,
                'certificate_number' => $certificate->certificate_number,
                'course_id' => $certificate->course_id,
                'enrollment_id' => $certificate->enrollment_id,
                'user_id' => $certificate->user_id,
                'firm_id' => $certificate->firm_id,
                'course_quarter_id' => $certificate->course_quarter_id,
                'source' => 'faculty_certification_readiness',
            ])
            ->log('certificate_issued');
    }
}
