<?php

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Invitation;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
});

function cfManufacturingScenarioForEnrollmentRelationships(): Scenario
{
    $cfProduct = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::where('product_id', $cfProduct->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

it('relates course enrollments invitations users and assigned firms end to end', function () {
    $scenario = cfManufacturingScenarioForEnrollmentRelationships();
    $course = Course::factory()->forScenario($scenario)->withInvitations(1)->create();
    $firm = Firm::factory()->for($course)->firmNumber(1)->create();
    $student = User::factory()->create();

    $enrollment = Enrollment::factory()->for($course)->for($student)->assignedToFirm($firm)->create();
    $invitation = Invitation::factory()->forCourse($course)->create(['email' => $student->email]);

    expect($enrollment->course->is($course))->toBeTrue()
        ->and($enrollment->user->is($student))->toBeTrue()
        ->and($enrollment->assignedFirm->is($firm))->toBeTrue()
        ->and($course->enrollments()->first()->is($enrollment))->toBeTrue()
        ->and($student->enrollments()->first()->is($enrollment))->toBeTrue()
        ->and($firm->assignedEnrollments()->first()->is($enrollment))->toBeTrue()
        ->and($invitation->course->is($course))->toBeTrue()
        ->and($course->invitations()->whereKey($invitation->id)->exists())->toBeTrue();
});

it('keeps enrollments and invitations isolated across courses', function () {
    $scenario = cfManufacturingScenarioForEnrollmentRelationships();
    $courseA = Course::factory()->forScenario($scenario)->create();
    $courseB = Course::factory()->forScenario($scenario)->create();
    $courseAFirm = Firm::factory()->for($courseA)->firmNumber(1)->create();
    $courseBFirm = Firm::factory()->for($courseB)->firmNumber(1)->create();

    $courseAEnrollment = Enrollment::factory()->for($courseA)->assignedToFirm($courseAFirm)->create();
    $courseBEnrollment = Enrollment::factory()->for($courseB)->assignedToFirm($courseBFirm)->create();
    $courseAInvitation = Invitation::factory()->forCourse($courseA)->create();
    $courseBInvitation = Invitation::factory()->forCourse($courseB)->create();

    expect($courseA->enrollments()->pluck('id')->all())->toBe([$courseAEnrollment->id])
        ->and($courseB->enrollments()->pluck('id')->all())->toBe([$courseBEnrollment->id])
        ->and($courseA->invitations()->pluck('id')->all())->toBe([$courseAInvitation->id])
        ->and($courseB->invitations()->pluck('id')->all())->toBe([$courseBInvitation->id])
        ->and($courseA->enrollments()->whereKey($courseBEnrollment->id)->exists())->toBeFalse()
        ->and($courseB->enrollments()->whereKey($courseAEnrollment->id)->exists())->toBeFalse()
        ->and($courseA->invitations()->whereKey($courseBInvitation->id)->exists())->toBeFalse()
        ->and($courseB->invitations()->whereKey($courseAInvitation->id)->exists())->toBeFalse();
});

it('returns only the assigned enrollments for each firm', function () {
    $course = Course::factory()->forScenario(cfManufacturingScenarioForEnrollmentRelationships())->create();
    $firstFirm = Firm::factory()->for($course)->firmNumber(1)->create();
    $secondFirm = Firm::factory()->for($course)->firmNumber(2)->create();
    $firstEnrollment = Enrollment::factory()->for($course)->assignedToFirm($firstFirm)->create();
    $secondEnrollment = Enrollment::factory()->for($course)->assignedToFirm($secondFirm)->create();

    expect($firstEnrollment->assignedFirm->is($firstFirm))->toBeTrue()
        ->and($secondEnrollment->assignedFirm->is($secondFirm))->toBeTrue()
        ->and($firstFirm->assignedEnrollments()->pluck('id')->all())->toBe([$firstEnrollment->id])
        ->and($secondFirm->assignedEnrollments()->pluck('id')->all())->toBe([$secondEnrollment->id]);
});

