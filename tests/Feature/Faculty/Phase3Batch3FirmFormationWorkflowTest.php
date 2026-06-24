<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\Firms\FirmManager;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function batch3FirmUser(array $attributes = [], RoleName ...$roles): User
{
    $user = User::factory()->create($attributes);

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function batch3FirmScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function batch3FirmCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => batch3FirmScenario()->id,
        'name' => 'Batch 3 Firm Formation Course',
        'state' => CourseState::FACULTY_STUDENTS_INVITED,
        'num_firms' => 3,
    ], $attributes));
}

function batch3FirmAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
{
    if ($role === 'primary') {
        $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();
    }

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => $role,
        'added_at' => now(),
    ]);
}

function batch3FirmEnrollment(Course $course, User $student): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ENROLLED,
        'registered_at' => now(),
        'assigned_to_firm_id' => null,
        'assigned_at' => null,
    ]);
}

it('proves the full faculty firm formation workflow end to end', function () {
    Notification::fake();

    $faculty = batch3FirmUser(['name' => 'Firm Formation Faculty'], RoleName::FACULTY);
    $course = batch3FirmCourse();
    batch3FirmAssignFaculty($course, $faculty);

    $firstEnrollment = batch3FirmEnrollment($course, batch3FirmUser(['name' => 'Student One'], RoleName::STUDENT));
    $secondEnrollment = batch3FirmEnrollment($course, batch3FirmUser(['name' => 'Student Two'], RoleName::STUDENT));
    $thirdEnrollment = batch3FirmEnrollment($course, batch3FirmUser(['name' => 'Student Three', 'email' => 'three@example.edu'], RoleName::STUDENT));

    $this->actingAs($faculty)
        ->get(route('faculty.courses.firms', $course))
        ->assertOk()
        ->assertSee('Firm Formation')
        ->assertSee('Student One')
        ->assertSee('Student Two')
        ->assertSee('Student Three');

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'Alpha Firm')
        ->set('initialMemberEnrollmentIds', [$firstEnrollment->id])
        ->call('createFirm')
        ->assertHasNoErrors()
        ->assertDispatched('firm-created')
        ->set('firmName', 'Beta Firm')
        ->set('initialMemberEnrollmentIds', [$secondEnrollment->id])
        ->call('createFirm')
        ->assertHasNoErrors()
        ->assertDispatched('firm-created')
        ->call('lockFirms')
        ->assertHasErrors(['lockFirms'])
        ->assertSee('Student Three &lt;three@example.edu&gt;', false);

    $alpha = Firm::query()->where('course_id', $course->id)->where('name', 'Alpha Firm')->firstOrFail();
    $beta = Firm::query()->where('course_id', $course->id)->where('name', 'Beta Firm')->firstOrFail();

    expect($firstEnrollment->fresh()->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($firstEnrollment->fresh()->assigned_to_firm_id)->toBe($alpha->id)
        ->and($secondEnrollment->fresh()->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($secondEnrollment->fresh()->assigned_to_firm_id)->toBe($beta->id)
        ->and($thirdEnrollment->fresh()->state)->toBe(EnrollmentState::ENROLLED)
        ->and(FirmTeamMember::query()->whereIn('user_id', [$firstEnrollment->user_id, $secondEnrollment->user_id])->count())->toBe(2)
        ->and($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course->fresh()])
        ->set('addMemberFirmId', $beta->id)
        ->set('addMemberEnrollmentId', $thirdEnrollment->id)
        ->call('addMember')
        ->assertHasNoErrors()
        ->assertDispatched('firm-member-added')
        ->call('lockFirms')
        ->assertHasNoErrors()
        ->assertDispatched('firms-locked')
        ->assertSee('Read-only / locked');

    $course->refresh();

    expect($course->state)->toBe(CourseState::FACULTY_GROUPS_FORMED)
        ->and($thirdEnrollment->fresh()->state)->toBe(EnrollmentState::ASSIGNED)
        ->and($thirdEnrollment->fresh()->assigned_to_firm_id)->toBe($beta->id);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->set('firmName', 'Late Firm')
        ->call('createFirm')
        ->assertHasErrors(['firmName'])
        ->set('addMemberFirmId', $alpha->id)
        ->set('addMemberEnrollmentId', $thirdEnrollment->id)
        ->call('addMember')
        ->assertHasErrors(['addMemberEnrollmentId'])
        ->call('removeMember', FirmTeamMember::query()->where('firm_id', $alpha->id)->firstOrFail()->id)
        ->assertHasErrors(['addMemberEnrollmentId']);

    expect(Activity::query()->where('log_name', 'firm')->where('description', 'firm created')->count())->toBe(2)
        ->and(Activity::query()->where('log_name', 'firm_member')->whereIn('description', ['firm member added'])->count())->toBe(3)
        ->and(Activity::query()->where('log_name', 'course_state')->where('subject_type', Course::class)->where('subject_id', $course->id)->where('properties->new_state', CourseState::FACULTY_GROUPS_FORMED->value)->exists())->toBeTrue()
        ->and(DB::table('engine_results')->count())->toBe(0)
        ->and(DB::getSchemaBuilder()->hasTable('certifications'))->toBeFalse();

    Notification::assertNothingSent();
});
