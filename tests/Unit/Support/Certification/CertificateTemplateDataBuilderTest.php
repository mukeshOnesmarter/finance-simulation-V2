<?php

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Institution;
use App\Models\User;
use App\Support\Certification\CertificateTemplateDataBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function certificateTemplateBuilderBuild(Certificate $certificate): array
{
    return app(CertificateTemplateDataBuilder::class)->build($certificate);
}

function certificateTemplateBuilderFixture(array $certificateOverrides = []): array
{
    $student = User::factory()->create([
        'name' => 'Avery Student',
        'email' => 'avery.student@example.test',
    ]);
    $issuer = User::factory()->create([
        'name' => 'Morgan Faculty',
        'email' => 'morgan.faculty@example.test',
    ]);
    $institution = Institution::factory()->create([
        'name' => 'Flexee University',
    ]);
    $course = Course::factory()->forInstitution($institution)->create([
        'name' => 'Corporate Finance Capstone',
        'session_code' => 'CF202605',
    ]);
    $firm = Firm::factory()->for($course)->create([
        'name' => 'Northstar Manufacturing',
    ]);
    $quarter = CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 4,
    ]);
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'assigned_to_firm_id' => $firm->id,
    ]);
    $issuedAt = Carbon::parse('2026-05-20 14:30:00');

    $certificate = Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($course)
        ->forFirm($firm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-CF202605-'.$enrollment->id,
            'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
            'issued_at' => $issuedAt,
            'metadata' => [
                'source' => 'test',
                'internal_note' => 'do not expose',
            ],
        ], $certificateOverrides));

    return compact('student', 'issuer', 'institution', 'course', 'firm', 'quarter', 'enrollment', 'certificate');
}

it('builds complete template data for an issued certificate', function () {
    [
        'student' => $student,
        'issuer' => $issuer,
        'institution' => $institution,
        'course' => $course,
        'firm' => $firm,
        'quarter' => $quarter,
        'certificate' => $certificate,
    ] = certificateTemplateBuilderFixture();

    $data = certificateTemplateBuilderBuild($certificate);

    expect($data['certificate']['id'])->toBe($certificate->id)
        ->and($data['certificate']['certificate_number'])->toBe($certificate->certificate_number)
        ->and($data['certificate']['status'])->toBe(Certificate::STATUS_ISSUED_PENDING_GENERATION)
        ->and($data['certificate']['issued_at'])->toBe('2026-05-20 14:30:00')
        ->and($data['certificate']['issued_date_display'])->toBe('May 20, 2026')
        ->and($data['student'])->toMatchArray([
            'id' => $student->id,
            'name' => 'Avery Student',
            'email' => 'avery.student@example.test',
        ])
        ->and($data['course'])->toMatchArray([
            'id' => $course->id,
            'name' => 'Corporate Finance Capstone',
            'session_code' => 'CF202605',
        ])
        ->and($data['institution'])->toMatchArray([
            'id' => $institution->id,
            'name' => 'Flexee University',
        ])
        ->and($data['firm'])->toMatchArray([
            'id' => $firm->id,
            'name' => 'Northstar Manufacturing',
        ])
        ->and($data['quarter'])->toMatchArray([
            'id' => $quarter->id,
            'quarter_number' => 4,
        ])
        ->and($data['issuer'])->toMatchArray([
            'id' => $issuer->id,
            'name' => 'Morgan Faculty',
            'email' => 'morgan.faculty@example.test',
        ])
        ->and($data['program']['title'])->toBe('FLEXEE Corporate Finance Manufacturing Simulation')
        ->and($data['program']['completion_text'])->toBe('has successfully completed the FLEXEE Corporate Finance Manufacturing simulation.');
});

it('handles nullable firm course quarter and issuer safely', function () {
    ['certificate' => $certificate] = certificateTemplateBuilderFixture([
        'firm_id' => null,
        'course_quarter_id' => null,
        'issued_by_user_id' => null,
    ]);

    $data = certificateTemplateBuilderBuild($certificate->fresh());

    expect($data['firm'])->toBe([
        'id' => null,
        'name' => null,
    ])->and($data['quarter'])->toBe([
        'id' => null,
        'quarter_number' => null,
    ])->and($data['issuer'])->toBe([
        'id' => null,
        'name' => null,
        'email' => null,
    ]);
});

it('includes revoked fields and revoked by details for revoked certificates', function () {
    $revoker = User::factory()->create([
        'name' => 'Riley Reviewer',
        'email' => 'riley.reviewer@example.test',
    ]);
    ['certificate' => $certificate] = certificateTemplateBuilderFixture([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => Carbon::parse('2026-06-01 09:15:00'),
        'revoked_by_user_id' => $revoker->id,
        'revocation_reason' => 'Academic integrity review',
    ]);

    $data = certificateTemplateBuilderBuild($certificate->fresh());

    expect($data['certificate']['status'])->toBe(Certificate::STATUS_REVOKED)
        ->and($data['certificate']['revoked_at'])->toBe('2026-06-01 09:15:00')
        ->and($data['certificate']['revoked_date_display'])->toBe('Jun 1, 2026')
        ->and($data['certificate']['revocation_reason'])->toBe('Academic integrity review')
        ->and($data['revoked_by'])->toMatchArray([
            'id' => $revoker->id,
            'name' => 'Riley Reviewer',
            'email' => 'riley.reviewer@example.test',
        ]);
});

it('sets public verification fields to disabled placeholders', function () {
    ['certificate' => $certificate] = certificateTemplateBuilderFixture();

    $data = certificateTemplateBuilderBuild($certificate);

    expect($data['verification'])->toBe([
        'public_verification_enabled' => false,
        'verification_url' => null,
    ]);
});

it('does not expose arbitrary metadata', function () {
    ['certificate' => $certificate] = certificateTemplateBuilderFixture([
        'metadata' => [
            'source' => 'faculty_certification_readiness',
            'internal_note' => 'private',
            'debug_payload' => ['secret' => true],
        ],
    ]);

    $data = certificateTemplateBuilderBuild($certificate);

    expect(array_key_exists('metadata', $data))->toBeFalse()
        ->and(json_encode($data))->not->toContain('internal_note')
        ->and(json_encode($data))->not->toContain('debug_payload')
        ->and(json_encode($data))->not->toContain('private');
});

it('does not mutate certificate or related database rows', function () {
    [
        'student' => $student,
        'issuer' => $issuer,
        'course' => $course,
        'firm' => $firm,
        'quarter' => $quarter,
        'certificate' => $certificate,
    ] = certificateTemplateBuilderFixture();
    $before = [
        'certificate' => $certificate->fresh()->getAttributes(),
        'student' => $student->fresh()->getAttributes(),
        'issuer' => $issuer->fresh()->getAttributes(),
        'course' => $course->fresh()->getAttributes(),
        'firm' => $firm->fresh()->getAttributes(),
        'quarter' => $quarter->fresh()->getAttributes(),
    ];

    certificateTemplateBuilderBuild($certificate->fresh());

    expect([
        'certificate' => $certificate->fresh()->getAttributes(),
        'student' => $student->fresh()->getAttributes(),
        'issuer' => $issuer->fresh()->getAttributes(),
        'course' => $course->fresh()->getAttributes(),
        'firm' => $firm->fresh()->getAttributes(),
        'quarter' => $quarter->fresh()->getAttributes(),
    ])->toBe($before);
});

it('works for issued pending generation generated and revoked statuses', function (string $status) {
    $overrides = ['status' => $status];

    if ($status === Certificate::STATUS_REVOKED) {
        $overrides['revoked_at'] = Carbon::parse('2026-06-02 08:00:00');
        $overrides['revocation_reason'] = 'Revoked test';
    }

    ['certificate' => $certificate] = certificateTemplateBuilderFixture($overrides);

    $data = certificateTemplateBuilderBuild($certificate->fresh());

    expect($data['certificate']['status'])->toBe($status)
        ->and($data['certificate']['certificate_number'])->toBe($certificate->certificate_number);
})->with([
    Certificate::STATUS_ISSUED_PENDING_GENERATION,
    Certificate::STATUS_GENERATED,
    Certificate::STATUS_REVOKED,
]);

