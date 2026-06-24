<?php

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Product;
use App\Models\Scenario;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
});

function cfManufacturingScenarioForQuarterRelationships(): Scenario
{
    $cfProduct = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::where('product_id', $cfProduct->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

it('creates course quarters and decision enablements against seeded scenario categories', function () {
    $scenario = cfManufacturingScenarioForQuarterRelationships();
    $course = Course::factory()
        ->forScenario($scenario)
        ->withQuarters(4)
        ->withDecisionEnablements()
        ->create();

    expect($course->quarters()->orderBy('quarter_number')->pluck('quarter_number')->all())->toBe([1, 2, 3, 4])
        ->and($course->decisionEnablements)->toHaveCount($scenario->decisionCategories()->count())
        ->and($course->decisionEnablements()->where('quarter_number', 1)->count())->toBe($scenario->decisionCategories()->count());
});

it('keeps quarters and decision enablements isolated across courses', function () {
    $scenario = cfManufacturingScenarioForQuarterRelationships();
    $courseA = Course::factory()->forScenario($scenario)->create();
    $courseB = Course::factory()->forScenario($scenario)->create();
    $courseAQuarter = CourseQuarter::factory()->for($courseA)->quarterNumber(1)->create();
    $courseBQuarter = CourseQuarter::factory()->for($courseB)->quarterNumber(1)->create();
    $category = $scenario->decisionCategories()->orderBy('sort_order')->firstOrFail();

    $courseAEnablement = CourseQuarterDecisionEnabled::create([
        'course_id' => $courseA->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $category->id,
    ]);
    $courseBEnablement = CourseQuarterDecisionEnabled::create([
        'course_id' => $courseB->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $category->id,
    ]);

    expect($courseA->quarters()->pluck('id')->all())->toBe([$courseAQuarter->id])
        ->and($courseB->quarters()->pluck('id')->all())->toBe([$courseBQuarter->id])
        ->and($courseA->decisionEnablements()->pluck('id')->all())->toBe([$courseAEnablement->id])
        ->and($courseB->decisionEnablements()->pluck('id')->all())->toBe([$courseBEnablement->id])
        ->and($courseA->quarters()->whereKey($courseBQuarter->id)->exists())->toBeFalse()
        ->and($courseB->quarters()->whereKey($courseAQuarter->id)->exists())->toBeFalse()
        ->and($courseA->decisionEnablements()->whereKey($courseBEnablement->id)->exists())->toBeFalse()
        ->and($courseB->decisionEnablements()->whereKey($courseAEnablement->id)->exists())->toBeFalse();
});

