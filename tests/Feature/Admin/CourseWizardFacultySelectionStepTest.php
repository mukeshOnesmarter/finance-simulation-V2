<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Admin\Courses\Wizard\FacultySelectionStep;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function facultyStepUser(RoleName $role = RoleName::ADMIN, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

function facultyStepScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyStepCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyStepScenario()->id,
        'state' => CourseState::DEMAND_GENERATED,
        'primary_faculty_user_id' => null,
    ], $attributes));
}

it('allows admins to access step five for demand generated courses', function () {
    $course = facultyStepCourse();

    $this->actingAs(facultyStepUser(RoleName::ADMIN))
        ->get(route('admin.courses.wizard.faculty', $course))
        ->assertOk()
        ->assertSee('Faculty')
        ->assertSee('Faculty selection')
        ->assertSee($course->name)
        ->assertSee(CourseState::DEMAND_GENERATED->value);
});

it('denies faculty and students from step five', function (RoleName $role) {
    $course = facultyStepCourse();

    $this->actingAs(facultyStepUser($role))
        ->get(route('admin.courses.wizard.faculty', $course))
        ->assertForbidden();
})->with([
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);

it('shows only users with the faculty role as selectable faculty', function () {
    $course = facultyStepCourse();
    $faculty = facultyStepUser(RoleName::FACULTY, ['name' => 'Faculty Visible', 'email' => 'faculty-visible@example.com']);
    $admin = facultyStepUser(RoleName::ADMIN, ['name' => 'Admin Hidden', 'email' => 'admin-hidden@example.com']);
    $student = facultyStepUser(RoleName::STUDENT, ['name' => 'Student Hidden', 'email' => 'student-hidden@example.com']);

    $this->actingAs(facultyStepUser(RoleName::ADMIN))
        ->get(route('admin.courses.wizard.faculty', $course))
        ->assertOk()
        ->assertSee($faculty->email)
        ->assertDontSee($admin->email)
        ->assertDontSee($student->email);
});

it('requires primary faculty and rejects non faculty primary users', function () {
    $course = facultyStepCourse();
    $student = facultyStepUser(RoleName::STUDENT);

    $this->actingAs(facultyStepUser(RoleName::ADMIN));

    Livewire::test(FacultySelectionStep::class, ['course' => $course])
        ->set('primary_faculty_user_id', '')
        ->call('save')
        ->assertHasErrors(['primary_faculty_user_id' => 'required'])
        ->set('primary_faculty_user_id', $student->id)
        ->call('save')
        ->assertHasErrors(['primary_faculty_user_id']);
});

it('rejects admin and student users submitted as co faculty', function () {
    $course = facultyStepCourse();
    $faculty = facultyStepUser(RoleName::FACULTY);
    $admin = facultyStepUser(RoleName::ADMIN);
    $student = facultyStepUser(RoleName::STUDENT);

    $this->actingAs(facultyStepUser(RoleName::ADMIN));

    Livewire::test(FacultySelectionStep::class, ['course' => $course])
        ->set('primary_faculty_user_id', $faculty->id)
        ->set('co_faculty_user_ids', [$admin->id, $student->id])
        ->call('save')
        ->assertHasErrors(['co_faculty_user_ids.0', 'co_faculty_user_ids.1']);
});

it('saves primary and co faculty assignments with audit metadata and advances state', function () {
    $admin = facultyStepUser(RoleName::ADMIN);
    $course = facultyStepCourse();
    $primary = facultyStepUser(RoleName::FACULTY);
    $coFacultyOne = facultyStepUser(RoleName::FACULTY);
    $coFacultyTwo = facultyStepUser(RoleName::FACULTY);

    $this->actingAs($admin);

    Livewire::test(FacultySelectionStep::class, ['course' => $course])
        ->set('primary_faculty_user_id', $primary->id)
        ->set('co_faculty_user_ids', [$coFacultyOne->id, $coFacultyTwo->id])
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.deploy', $course));

    $course->refresh();
    $primaryAssignment = CourseFaculty::query()
        ->where('course_id', $course->id)
        ->where('user_id', $primary->id)
        ->firstOrFail();
    $coAssignments = CourseFaculty::query()
        ->where('course_id', $course->id)
        ->whereIn('user_id', [$coFacultyOne->id, $coFacultyTwo->id])
        ->get();

    expect($course->primary_faculty_user_id)->toBe($primary->id)
        ->and($course->state)->toBe(CourseState::FACULTY_ASSIGNED)
        ->and($primaryAssignment->role)->toBe('primary')
        ->and($primaryAssignment->added_by_admin_id)->toBe($admin->id)
        ->and($primaryAssignment->added_at)->not->toBeNull()
        ->and($coAssignments)->toHaveCount(2)
        ->and($coAssignments->pluck('role')->unique()->values()->all())->toBe(['co'])
        ->and($coAssignments->every(fn (CourseFaculty $assignment): bool => $assignment->added_by_admin_id === $admin->id && $assignment->added_at !== null))->toBeTrue();

    $activity = Activity::query()->where('log_name', 'course_state')->latest('id')->firstOrFail();

    expect($activity->subject_id)->toBe($course->id)
        ->and($activity->causer_id)->toBe($admin->id)
        ->and($activity->properties->get('old_state'))->toBe(CourseState::DEMAND_GENERATED->value)
        ->and($activity->properties->get('new_state'))->toBe(CourseState::FACULTY_ASSIGNED->value)
        ->and($activity->properties->get('reason'))->toBe('Faculty assigned');
});

it('is idempotent when re-saving the same faculty selection', function () {
    $course = facultyStepCourse();
    $primary = facultyStepUser(RoleName::FACULTY);
    $coFaculty = facultyStepUser(RoleName::FACULTY);

    $this->actingAs(facultyStepUser(RoleName::ADMIN));

    Livewire::test(FacultySelectionStep::class, ['course' => $course])
        ->set('primary_faculty_user_id', $primary->id)
        ->set('co_faculty_user_ids', [$coFaculty->id])
        ->call('save');

    $firstCount = CourseFaculty::query()->where('course_id', $course->id)->count();

    Livewire::test(FacultySelectionStep::class, ['course' => $course->refresh()])
        ->set('primary_faculty_user_id', $primary->id)
        ->set('co_faculty_user_ids', [$coFaculty->id])
        ->call('save');

    expect(CourseFaculty::query()->where('course_id', $course->id)->count())->toBe($firstCount)
        ->and(CourseFaculty::query()->where('course_id', $course->id)->where('user_id', $primary->id)->count())->toBe(1)
        ->and(CourseFaculty::query()->where('course_id', $course->id)->where('user_id', $coFaculty->id)->count())->toBe(1)
        ->and(Activity::query()->where('subject_id', $course->id)->where('log_name', 'course_state')->count())->toBe(1);
});

it('removes co faculty that are no longer selected', function () {
    $course = facultyStepCourse(['state' => CourseState::FACULTY_ASSIGNED]);
    $primary = facultyStepUser(RoleName::FACULTY);
    $keptCoFaculty = facultyStepUser(RoleName::FACULTY);
    $removedCoFaculty = facultyStepUser(RoleName::FACULTY);

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $primary->id,
        'role' => 'primary',
        'added_by_admin_id' => facultyStepUser(RoleName::ADMIN)->id,
        'added_at' => now(),
    ]);
    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $keptCoFaculty->id,
        'role' => 'co',
        'added_by_admin_id' => facultyStepUser(RoleName::ADMIN)->id,
        'added_at' => now(),
    ]);
    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $removedCoFaculty->id,
        'role' => 'co',
        'added_by_admin_id' => facultyStepUser(RoleName::ADMIN)->id,
        'added_at' => now(),
    ]);

    $this->actingAs(facultyStepUser(RoleName::ADMIN));

    Livewire::test(FacultySelectionStep::class, ['course' => $course])
        ->set('primary_faculty_user_id', $primary->id)
        ->set('co_faculty_user_ids', [$keptCoFaculty->id])
        ->call('save');

    expect(CourseFaculty::query()->where('course_id', $course->id)->where('user_id', $keptCoFaculty->id)->exists())->toBeTrue()
        ->and(CourseFaculty::query()->where('course_id', $course->id)->where('user_id', $removedCoFaculty->id)->exists())->toBeFalse();
});

it('changes primary faculty and updates the primary relationship correctly', function () {
    $course = facultyStepCourse(['state' => CourseState::FACULTY_ASSIGNED]);
    $oldPrimary = facultyStepUser(RoleName::FACULTY);
    $newPrimary = facultyStepUser(RoleName::FACULTY);

    $course->forceFill(['primary_faculty_user_id' => $oldPrimary->id])->save();
    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $oldPrimary->id,
        'role' => 'primary',
        'added_by_admin_id' => facultyStepUser(RoleName::ADMIN)->id,
        'added_at' => now(),
    ]);

    $this->actingAs(facultyStepUser(RoleName::ADMIN));

    Livewire::test(FacultySelectionStep::class, ['course' => $course])
        ->assertSet('primary_faculty_user_id', $oldPrimary->id)
        ->set('primary_faculty_user_id', $newPrimary->id)
        ->set('co_faculty_user_ids', [])
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.deploy', $course));

    expect($course->refresh()->primary_faculty_user_id)->toBe($newPrimary->id)
        ->and(CourseFaculty::query()->where('course_id', $course->id)->where('user_id', $oldPrimary->id)->exists())->toBeFalse()
        ->and(CourseFaculty::query()->where('course_id', $course->id)->where('user_id', $newPrimary->id)->where('role', 'primary')->exists())->toBeTrue()
        ->and($course->state)->toBe(CourseState::FACULTY_ASSIGNED)
        ->and(Activity::query()->where('subject_id', $course->id)->where('log_name', 'course_state')->count())->toBe(0);
});

it('creates no firms notifications deployment or engine records', function () {
    Bus::fake();
    Queue::fake();
    Notification::fake();

    $course = facultyStepCourse();
    $primary = facultyStepUser(RoleName::FACULTY);

    $this->actingAs(facultyStepUser(RoleName::ADMIN));

    Livewire::test(FacultySelectionStep::class, ['course' => $course])
        ->set('primary_faculty_user_id', $primary->id)
        ->set('co_faculty_user_ids', [])
        ->call('save');

    Bus::assertNothingDispatched();
    Queue::assertNothingPushed();
    Notification::assertNothingSent();

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(\Illuminate\Support\Facades\DB::table('engine_results')->count())->toBe(0)
        ->and($course->refresh()->deployed_to_faculty_at)->toBeNull()
        ->and($course->deployed_to_students_at)->toBeNull();
});


