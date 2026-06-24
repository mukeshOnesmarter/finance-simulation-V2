<?php

use App\Enums\CourseQuarterState;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, RefreshDatabase::class);

function createScenarioDecisionCategory(): ScenarioDecisionCategory
{
    return ScenarioDecisionCategory::create([
        'scenario_id' => Course::factory()->create()->scenario_id,
        'code' => 'forecasting_'.fake()->unique()->numberBetween(1000, 9999),
        'display_name' => 'Forecasting',
        'sort_order' => 1,
        'input_fields' => [
            'fields' => [],
            'version' => '1.0',
            'source' => 'test',
        ],
    ]);
}

it('creates the course quarter schema', function () {
    expect(Schema::hasTable('course_quarters'))->toBeTrue()
        ->and(Schema::hasColumns('course_quarters', [
            'id',
            'course_id',
            'quarter_number',
            'start_date',
            'end_date',
            'state',
            'phase',
            'is_build_phase_final',
            'is_adversarial_phase_final',
            'is_post_bid_phase_final',
            'opened_at',
            'decision_deadline_at',
            'certification_deadline_at',
            'closed_at',
            'released_at',
            'closed_by_user_id',
            'close_reason',
            'created_at',
            'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasTable('course_quarter_decisions_enabled'))->toBeTrue()
        ->and(Schema::hasColumns('course_quarter_decisions_enabled', [
            'id',
            'course_id',
            'quarter_number',
            'scenario_decision_category_id',
            'enabled',
            'read_only',
            'created_at',
            'updated_at',
        ]))->toBeTrue();
});

it('allows a course to have multiple quarters', function () {
    $course = Course::factory()->create();
    $firstQuarter = CourseQuarter::factory()->for($course)->create(['quarter_number' => 1]);
    $secondQuarter = CourseQuarter::factory()->for($course)->create(['quarter_number' => 2]);

    expect($course->quarters)->toHaveCount(2)
        ->and($course->quarters->first()->is($firstQuarter))->toBeTrue()
        ->and($secondQuarter->course->is($course))->toBeTrue();
});

it('prevents duplicate quarter numbers within the same course', function () {
    $course = Course::factory()->create();

    CourseQuarter::factory()->for($course)->create(['quarter_number' => 1]);

    expect(fn () => CourseQuarter::factory()->for($course)->create(['quarter_number' => 1]))
        ->toThrow(QueryException::class);
});

it('allows the same quarter number across different courses', function () {
    CourseQuarter::factory()->create(['quarter_number' => 1]);
    CourseQuarter::factory()->create(['quarter_number' => 1]);

    expect(CourseQuarter::where('quarter_number', 1)->count())->toBe(2);
});

it('defaults course quarter state to locked', function () {
    $quarter = CourseQuarter::factory()->create(['state' => null]);

    expect($quarter->refresh()->state)->toBe(CourseQuarterState::LOCKED);
});

it('sets closed by user to null when the user is deleted', function () {
    $user = User::factory()->create();
    $quarter = CourseQuarter::factory()->create(['closed_by_user_id' => $user->id]);

    $user->delete();

    expect($quarter->refresh()->closed_by_user_id)->toBeNull();
});

it('cascades course quarters when a course is deleted', function () {
    $course = Course::factory()->create();
    $quarter = CourseQuarter::factory()->for($course)->create(['quarter_number' => 1]);

    $course->delete();

    $this->assertDatabaseMissing('course_quarters', [
        'id' => $quarter->id,
    ]);
});

it('links decision enablement to course quarter number and scenario decision category', function () {
    $course = Course::factory()->create();
    $category = createScenarioDecisionCategory();

    $enablement = CourseQuarterDecisionEnabled::create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $category->id,
    ]);

    expect($enablement->enabled)->toBeTrue()
        ->and($enablement->read_only)->toBeFalse()
        ->and($enablement->course->is($course))->toBeTrue()
        ->and($enablement->scenarioDecisionCategory->is($category))->toBeTrue()
        ->and($course->decisionEnablements()->first()->is($enablement))->toBeTrue()
        ->and($category->courseQuarterDecisionEnablements()->first()->is($enablement))->toBeTrue();
});

it('prevents duplicate decision enablement for the same course quarter and category', function () {
    $course = Course::factory()->create();
    $category = createScenarioDecisionCategory();

    CourseQuarterDecisionEnabled::create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $category->id,
    ]);

    expect(fn () => CourseQuarterDecisionEnabled::create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $category->id,
    ]))->toThrow(QueryException::class);
});

it('cascades decision enablement records when a course is deleted', function () {
    $course = Course::factory()->create();
    $category = createScenarioDecisionCategory();
    $enablement = CourseQuarterDecisionEnabled::create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $category->id,
    ]);

    $course->delete();

    $this->assertDatabaseMissing('course_quarter_decisions_enabled', [
        'id' => $enablement->id,
    ]);
});

it('restricts deleting decision categories referenced by decision enablement records', function () {
    $category = createScenarioDecisionCategory();

    CourseQuarterDecisionEnabled::create([
        'course_id' => Course::factory()->create()->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $category->id,
    ]);

    expect(fn () => $category->delete())->toThrow(QueryException::class);
});
