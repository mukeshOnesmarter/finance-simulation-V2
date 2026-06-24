<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\FirmState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
});

function batch2LayerScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

it('builds and transitions a complete non ui batch 2 course firm data scenario', function () {
    $institution = Institution::factory()->create();
    $scenario = batch2LayerScenario();
    $primaryFaculty = User::factory()->create();
    $coFaculty = User::factory()->create();
    $student = User::factory()->create();
    $actor = User::factory()->create();

    $course = Course::factory()
        ->forInstitution($institution)
        ->forScenario($scenario)
        ->withPrimaryFaculty($primaryFaculty)
        ->create();

    CourseFaculty::create([
        'course_id' => $course->id,
        'user_id' => $coFaculty->id,
        'role' => 'co',
        'added_by_admin_id' => $actor->id,
        'added_at' => now(),
    ]);

    $quarters = collect(range(1, 4))->map(fn (int $quarterNumber) => CourseQuarter::factory()
        ->for($course)
        ->quarterNumber($quarterNumber)
        ->create(['state' => CourseQuarterState::PENDING]));

    $categories = $scenario->decisionCategories()->orderBy('sort_order')->get();
    foreach ($quarters as $quarter) {
        foreach ($categories as $category) {
            CourseQuarterDecisionEnabled::create([
                'course_id' => $course->id,
                'quarter_number' => $quarter->quarter_number,
                'scenario_decision_category_id' => $category->id,
            ]);
        }
    }

    $firstFirm = Firm::factory()->for($course)->firmNumber(1)->create();
    $secondFirm = Firm::factory()->for($course)->firmNumber(2)->create();
    FirmTeamMember::factory()->for($firstFirm)->for($student)->create(['active' => true]);
    FirmTeamMember::factory()->for($secondFirm)->create(['active' => true]);

    $enrollment = Enrollment::factory()->for($course)->for($student)->create(['registered_at' => null, 'assigned_at' => null]);
    Invitation::factory()->forCourse($course)->create(['email' => $student->email]);

    $course->advanceToQuartersConfigured($actor, 'quarters configured')
        ->advanceToDecisionsConfigured($actor)
        ->advanceToDemandGenerated($actor)
        ->advanceToFacultyAssigned($actor)
        ->advanceToDeployedToFaculty($actor)
        ->advanceToFacultyStudentsInvited($actor)
        ->advanceToFacultyGroupsFormed($actor)
        ->advanceToDeployedToStudents($actor)
        ->advanceToActive($actor);

    $firstQuarter = $quarters->first();
    $firstQuarter->open($actor)
        ->closeDecisions($actor)
        ->startProcessing($actor)
        ->release($actor);

    $firstFirm->markAutomated($actor, 'automation trial')
        ->markActive($actor)
        ->disband($actor);

    $enrollment->markEnrolled($actor)
        ->markAssigned($firstFirm, $actor)
        ->markActive($actor);

    $course->refresh();
    $firstQuarter->refresh();
    $firstFirm->refresh();
    $enrollment->refresh();

    expect($course->state)->toBe(CourseState::ACTIVE)
        ->and($firstQuarter->state)->toBe(CourseQuarterState::CLOSED_RELEASED)
        ->and($firstFirm->state)->toBe(FirmState::DISBANDED)
        ->and($enrollment->state)->toBe(EnrollmentState::ACTIVE)
        ->and($enrollment->assigned_to_firm_id)->toBe($firstFirm->id)
        ->and($institution->courses()->whereKey($course->id)->exists())->toBeTrue()
        ->and($course->primaryFaculty->is($primaryFaculty))->toBeTrue()
        ->and($course->faculty()->whereKey($coFaculty->id)->exists())->toBeTrue()
        ->and($course->quarters)->toHaveCount(4)
        ->and($course->decisionEnablements)->toHaveCount($categories->count() * 4)
        ->and($course->firms)->toHaveCount(2)
        ->and($firstFirm->teamMembers()->where('user_id', $student->id)->exists())->toBeTrue()
        ->and($course->enrollments()->whereKey($enrollment->id)->exists())->toBeTrue()
        ->and($course->invitations()->where('email', $student->email)->exists())->toBeTrue()
        ->and(Activity::where('log_name', 'course_state')->where('subject_id', $course->id)->count())->toBe(9)
        ->and(Activity::where('log_name', 'course_quarter_state')->where('subject_id', (string) $firstQuarter->id)->count())->toBe(4)
        ->and(Activity::where('log_name', 'firm_state')->where('subject_id', $firstFirm->id)->count())->toBe(3)
        ->and(Activity::where('log_name', 'enrollment_state')->where('subject_id', $enrollment->id)->count())->toBe(3)
        ->and(Activity::where('causer_id', $actor->id)->count())->toBe(19);
});

it('keeps batch 2 course relationships isolated across courses', function () {
    $scenario = batch2LayerScenario();
    $courseA = Course::factory()->forScenario($scenario)->withQuarters(2)->withInvitations(1)->create();
    $courseB = Course::factory()->forScenario($scenario)->withQuarters(2)->withInvitations(1)->create();
    $category = $scenario->decisionCategories()->orderBy('sort_order')->firstOrFail();

    $firmA = Firm::factory()->for($courseA)->firmNumber(1)->create();
    $firmB = Firm::factory()->for($courseB)->firmNumber(1)->create();
    $enrollmentA = Enrollment::factory()->for($courseA)->assignedToFirm($firmA)->create();
    $enrollmentB = Enrollment::factory()->for($courseB)->assignedToFirm($firmB)->create();
    $enablementA = CourseQuarterDecisionEnabled::create([
        'course_id' => $courseA->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $category->id,
    ]);
    $enablementB = CourseQuarterDecisionEnabled::create([
        'course_id' => $courseB->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $category->id,
    ]);

    expect($courseA->quarters()->count())->toBe(2)
        ->and($courseB->quarters()->count())->toBe(2)
        ->and($courseA->firms()->pluck('id')->all())->toBe([$firmA->id])
        ->and($courseB->firms()->pluck('id')->all())->toBe([$firmB->id])
        ->and($courseA->enrollments()->pluck('id')->all())->toBe([$enrollmentA->id])
        ->and($courseB->enrollments()->pluck('id')->all())->toBe([$enrollmentB->id])
        ->and($courseA->invitations()->count())->toBe(1)
        ->and($courseB->invitations()->count())->toBe(1)
        ->and($courseA->decisionEnablements()->pluck('id')->all())->toBe([$enablementA->id])
        ->and($courseB->decisionEnablements()->pluck('id')->all())->toBe([$enablementB->id])
        ->and($courseA->firms()->whereKey($firmB->id)->exists())->toBeFalse()
        ->and($courseB->firms()->whereKey($firmA->id)->exists())->toBeFalse()
        ->and($courseA->enrollments()->whereKey($enrollmentB->id)->exists())->toBeFalse()
        ->and($courseB->enrollments()->whereKey($enrollmentA->id)->exists())->toBeFalse();
});

