<?php

use App\Enums\CertificationState;
use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\FirmState;
use App\Enums\FirmTeamRole;

it('defines the approved core state enum values exactly', function (string $enumClass, array $expectedValues) {
    $cases = $enumClass::cases();

    expect(array_map(static fn (BackedEnum $case): string => $case->name, $cases))->toBe($expectedValues)
        ->and(array_map(static fn (BackedEnum $case): string => $case->value, $cases))->toBe($expectedValues)
        ->and($cases)->toHaveCount(count($expectedValues));
})->with([
    'course states' => [
        CourseState::class,
        [
            'CREATED',
            'QUARTERS_CONFIGURED',
            'DECISIONS_CONFIGURED',
            'DEMAND_GENERATED',
            'FACULTY_ASSIGNED',
            'DEPLOYED_TO_FACULTY',
            'FACULTY_STUDENTS_INVITED',
            'FACULTY_GROUPS_FORMED',
            'DEPLOYED_TO_STUDENTS',
            'ACTIVE',
            'COMPLETED',
        ],
    ],
    'course quarter states' => [
        CourseQuarterState::class,
        [
            'LOCKED',
            'PENDING',
            'OPEN',
            'CLOSED',
            'CLOSED_DECISIONS',
            'CLOSED_PROCESSING',
            'CLOSED_RELEASED',
        ],
    ],
    'certification states' => [
        CertificationState::class,
        [
            'NOT_STARTED',
            'OFFICER_1_SIGNED',
            'OFFICER_2_SIGNED',
            'CERTIFIED',
            'OVERRIDDEN',
        ],
    ],
    'enrollment states' => [
        EnrollmentState::class,
        [
            'INVITED',
            'ENROLLED',
            'ASSIGNED',
            'ACTIVE',
        ],
    ],
    'firm states' => [
        FirmState::class,
        [
            'ACTIVE',
            'AUTOMATED',
            'DISBANDED',
        ],
    ],
    'firm team roles' => [
        FirmTeamRole::class,
        [
            'MEMBER',
            'CEO_DESIGNATED',
            'CFO_DESIGNATED',
            'OFFICER',
        ],
    ],
]);
