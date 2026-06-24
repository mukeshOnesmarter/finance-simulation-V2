<?php

use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
});

function batch2AuthorizationScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function batch2AuthorizationUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

it('enforces authorization boundaries across two batch 2 courses', function () {
    $scenario = batch2AuthorizationScenario();
    $courseA = Course::factory()->forScenario($scenario)->create();
    $courseB = Course::factory()->forScenario($scenario)->create();
    $faculty = batch2AuthorizationUser(RoleName::FACULTY);
    $student = batch2AuthorizationUser(RoleName::STUDENT);
    $unrelated = User::factory()->create();

    CourseFaculty::create([
        'course_id' => $courseA->id,
        'user_id' => $faculty->id,
        'role' => 'co',
        'added_at' => now(),
    ]);

    $firmA = Firm::factory()->for($courseA)->firmNumber(1)->create();
    $firmB = Firm::factory()->for($courseB)->firmNumber(1)->create();
    FirmTeamMember::factory()->for($firmA)->for($student)->create(['active' => true]);

    $enrollmentA = Enrollment::factory()->for($courseA)->for($student)->assignedToFirm($firmA)->create();
    $enrollmentB = Enrollment::factory()->for($courseB)->assignedToFirm($firmB)->create();

    expect($faculty->can('view', $courseA))->toBeTrue()
        ->and($faculty->can('manage', $courseA))->toBeFalse()
        ->and($faculty->can('view', $firmA))->toBeTrue()
        ->and($faculty->can('manage', $firmA))->toBeTrue()
        ->and($faculty->can('view', $enrollmentA))->toBeTrue()
        ->and($faculty->can('manage', $enrollmentA))->toBeTrue()
        ->and($faculty->can('view', $courseB))->toBeFalse()
        ->and($faculty->can('manage', $courseB))->toBeFalse()
        ->and($faculty->can('view', $firmB))->toBeFalse()
        ->and($faculty->can('manage', $firmB))->toBeFalse()
        ->and($faculty->can('view', $enrollmentB))->toBeFalse()
        ->and($faculty->can('manage', $enrollmentB))->toBeFalse()
        ->and($student->can('view', $courseA))->toBeTrue()
        ->and($student->can('view', $courseB))->toBeFalse()
        ->and($student->can('view', $firmA))->toBeTrue()
        ->and($student->can('view', $firmB))->toBeFalse()
        ->and($student->can('view', $enrollmentA))->toBeTrue()
        ->and($student->can('view', $enrollmentB))->toBeFalse()
        ->and($unrelated->can('view', $courseA))->toBeFalse()
        ->and($unrelated->can('view', $courseB))->toBeFalse()
        ->and($unrelated->can('view', $firmA))->toBeFalse()
        ->and($unrelated->can('view', $firmB))->toBeFalse()
        ->and($unrelated->can('view', $enrollmentA))->toBeFalse()
        ->and($unrelated->can('view', $enrollmentB))->toBeFalse();
});
