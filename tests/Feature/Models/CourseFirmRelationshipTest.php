<?php

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Institution;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
});

function cfManufacturingScenarioForFirmRelationships(): Scenario
{
    $cfProduct = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::where('product_id', $cfProduct->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

it('creates a complete course firm structure with faculty quarters enablements enrollments and invitations', function () {
    $institution = Institution::factory()->create();
    $scenario = cfManufacturingScenarioForFirmRelationships();
    $primaryFaculty = User::factory()->create();

    $course = Course::factory()
        ->forInstitution($institution)
        ->forScenario($scenario)
        ->withPrimaryFaculty($primaryFaculty)
        ->withCourseFaculty(2)
        ->withQuarters(4)
        ->withDecisionEnablements()
        ->withInvitations(2)
        ->create();

    $firstFirm = Firm::factory()->for($course)->firmNumber(1)->withTeamMembers(2)->create();
    $secondFirm = Firm::factory()->for($course)->firmNumber(2)->withTeamMembers(2)->create();
    $assignedEnrollment = Enrollment::factory()->for($course)->assignedToFirm($firstFirm)->create();
    Enrollment::factory()->for($course)->assignedToFirm($secondFirm)->create();

    $course->refresh();

    expect($institution->courses()->first()->is($course))->toBeTrue()
        ->and($scenario->courses()->first()->is($course))->toBeTrue()
        ->and($course->institution->is($institution))->toBeTrue()
        ->and($course->scenario->is($scenario))->toBeTrue()
        ->and($course->primaryFaculty->is($primaryFaculty))->toBeTrue()
        ->and($course->faculty)->toHaveCount(2)
        ->and($course->quarters)->toHaveCount(4)
        ->and($course->decisionEnablements)->toHaveCount($scenario->decisionCategories()->count())
        ->and($course->firms)->toHaveCount(2)
        ->and($course->enrollments)->toHaveCount(2)
        ->and($course->invitations)->toHaveCount(2)
        ->and($firstFirm->course->is($course))->toBeTrue()
        ->and($firstFirm->teamMembers)->toHaveCount(2)
        ->and($firstFirm->assignedEnrollments()->first()->is($assignedEnrollment))->toBeTrue();
});

it('keeps firm and team relationships isolated across courses', function () {
    $scenario = cfManufacturingScenarioForFirmRelationships();
    $courseA = Course::factory()->forScenario($scenario)->create();
    $courseB = Course::factory()->forScenario($scenario)->create();

    $courseAFirm = Firm::factory()->for($courseA)->firmNumber(1)->create();
    $courseBFirm = Firm::factory()->for($courseB)->firmNumber(1)->create();
    $courseAUser = User::factory()->create();
    $courseBUser = User::factory()->create();

    FirmTeamMember::factory()->for($courseAFirm)->for($courseAUser)->create();
    FirmTeamMember::factory()->for($courseBFirm)->for($courseBUser)->create();

    expect($courseA->firms()->pluck('id')->all())->toBe([$courseAFirm->id])
        ->and($courseB->firms()->pluck('id')->all())->toBe([$courseBFirm->id])
        ->and($courseAFirm->teamMembers()->pluck('user_id')->all())->toBe([$courseAUser->id])
        ->and($courseBFirm->teamMembers()->pluck('user_id')->all())->toBe([$courseBUser->id])
        ->and($courseAFirm->teamMembers()->where('user_id', $courseBUser->id)->exists())->toBeFalse()
        ->and($courseBFirm->teamMembers()->where('user_id', $courseAUser->id)->exists())->toBeFalse()
        ->and($courseAUser->firms()->first()->is($courseAFirm))->toBeTrue()
        ->and($courseBUser->firms()->first()->is($courseBFirm))->toBeTrue();
});

