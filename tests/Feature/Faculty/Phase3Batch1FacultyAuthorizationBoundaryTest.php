<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Scenario;
use App\Models\User;
use App\Notifications\CourseDeployedToFaculty;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase3BoundaryUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase3BoundaryScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase3BoundaryCourse(string $name): Course
{
    return Course::factory()->create([
        'scenario_id' => phase3BoundaryScenario()->id,
        'name' => $name,
        'state' => CourseState::DEPLOYED_TO_FACULTY,
        'deployed_to_faculty_at' => now(),
    ]);
}

function phase3BoundaryAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function phase3BoundaryNotification(User $faculty, Course $course, string $message): string
{
    $id = (string) Str::uuid();

    DB::table('notifications')->insert([
        'id' => $id,
        'type' => CourseDeployedToFaculty::class,
        'notifiable_type' => User::class,
        'notifiable_id' => $faculty->id,
        'data' => json_encode([
            'course_id' => $course->id,
            'course_name' => $course->name,
            'institution' => $course->institution?->name,
            'scenario' => $course->scenario?->name,
            'session_code' => $course->session_code,
            'join_code' => $course->join_code,
            'message' => $message,
            'target_url' => route('faculty.courses.index'),
        ]),
        'read_at' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

it('enforces assigned faculty course boundaries across dashboard list and detail screens', function () {
    $facultyA = phase3BoundaryUser(RoleName::FACULTY);
    $facultyB = phase3BoundaryUser(RoleName::FACULTY);
    $courseA = phase3BoundaryCourse('Boundary Course A');
    $courseB = phase3BoundaryCourse('Boundary Course B');
    phase3BoundaryAssignFaculty($courseA, $facultyA);
    phase3BoundaryAssignFaculty($courseB, $facultyB);

    $this->actingAs($facultyA)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Boundary Course A')
        ->assertDontSee('Boundary Course B');

    $this->actingAs($facultyA)
        ->get(route('faculty.courses.index'))
        ->assertOk()
        ->assertSee('Boundary Course A')
        ->assertDontSee('Boundary Course B');

    $this->actingAs($facultyA)
        ->get(route('faculty.courses.show', $courseA))
        ->assertOk()
        ->assertSee('Boundary Course A');

    $this->actingAs($facultyA)
        ->get(route('faculty.courses.show', $courseB))
        ->assertForbidden();

    $this->actingAs($facultyB)
        ->get(route('faculty.courses.index'))
        ->assertOk()
        ->assertSee('Boundary Course B')
        ->assertDontSee('Boundary Course A');

    $this->actingAs($facultyB)
        ->get(route('faculty.courses.show', $courseB))
        ->assertOk()
        ->assertSee('Boundary Course B');
});

it('denies student and admin-only users from faculty routes', function (RoleName $role) {
    $user = phase3BoundaryUser($role);
    $course = phase3BoundaryCourse('Restricted Faculty Course');

    $this->actingAs($user)
        ->get(route('faculty.dashboard'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('faculty.courses.index'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('faculty.courses.show', $course))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('faculty.notifications.index'))
        ->assertForbidden();
})->with([
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('allows assigned multi-role admin faculty users while preserving assigned-course scoping', function () {
    $multiRoleUser = phase3BoundaryUser(RoleName::ADMIN, RoleName::FACULTY);
    $courseA = phase3BoundaryCourse('Multi Role Assigned Course');
    $courseB = phase3BoundaryCourse('Admin Visible But Not Faculty Assigned');
    phase3BoundaryAssignFaculty($courseA, $multiRoleUser);

    $this->actingAs($multiRoleUser)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Multi Role Assigned Course')
        ->assertDontSee('Admin Visible But Not Faculty Assigned');

    $this->actingAs($multiRoleUser)
        ->get(route('faculty.courses.index'))
        ->assertOk()
        ->assertSee('Multi Role Assigned Course')
        ->assertDontSee('Admin Visible But Not Faculty Assigned');

    $this->actingAs($multiRoleUser)
        ->get(route('faculty.courses.show', $courseA))
        ->assertOk();

    $this->actingAs($multiRoleUser)
        ->get(route('faculty.courses.show', $courseB))
        ->assertForbidden();
});

it('shows only the current faculty user notifications', function () {
    $facultyA = phase3BoundaryUser(RoleName::FACULTY);
    $facultyB = phase3BoundaryUser(RoleName::FACULTY);
    $courseA = phase3BoundaryCourse('Notification Course A');
    $courseB = phase3BoundaryCourse('Notification Course B');
    phase3BoundaryNotification($facultyA, $courseA, 'Faculty A deployment notice');
    phase3BoundaryNotification($facultyB, $courseB, 'Faculty B deployment notice');

    $this->actingAs($facultyA)
        ->get(route('faculty.notifications.index'))
        ->assertOk()
        ->assertSee('Faculty A deployment notice')
        ->assertSee('Notification Course A')
        ->assertDontSee('Faculty B deployment notice')
        ->assertDontSee('Notification Course B');
});
