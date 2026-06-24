<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\Firms\FirmManager;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function facultyFirmManagerAuthorizationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyFirmManagerAuthorizationCourse(array $attributes = []): Course
{
    $scenario = Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();

    return Course::factory()->create(array_merge([
        'scenario_id' => $scenario->id,
        'name' => 'Authorization Firm Course',
        'state' => CourseState::FACULTY_STUDENTS_INVITED,
    ], $attributes));
}

function facultyFirmManagerAuthorizationAssign(Course $course, User $faculty, string $role = 'primary'): void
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

it('allows assigned faculty to access the firm manager scaffold', function () {
    $faculty = facultyFirmManagerAuthorizationUser(RoleName::FACULTY);
    $course = facultyFirmManagerAuthorizationCourse();
    facultyFirmManagerAuthorizationAssign($course, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.firms', $course))
        ->assertOk()
        ->assertSee('Firm Formation')
        ->assertSee('Authorization Firm Course');

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->assertOk();
});

it('allows assigned co-faculty to access the firm manager scaffold', function () {
    $coFaculty = facultyFirmManagerAuthorizationUser(RoleName::FACULTY);
    $course = facultyFirmManagerAuthorizationCourse();
    facultyFirmManagerAuthorizationAssign($course, $coFaculty, 'co');

    $this->actingAs($coFaculty)
        ->get(route('faculty.courses.firms', $course))
        ->assertOk()
        ->assertSee('co');
});

it('denies unassigned faculty from the firm manager scaffold', function () {
    $faculty = facultyFirmManagerAuthorizationUser(RoleName::FACULTY);
    $course = facultyFirmManagerAuthorizationCourse();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.firms', $course))
        ->assertForbidden();
});

it('denies students and admin-only users from the firm manager scaffold', function (RoleName $role) {
    $user = facultyFirmManagerAuthorizationUser($role);
    $course = facultyFirmManagerAuthorizationCourse();

    $this->actingAs($user)
        ->get(route('faculty.courses.firms', $course))
        ->assertForbidden();
})->with([
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('allows assigned multi-role admin faculty users only for assigned courses', function () {
    $user = facultyFirmManagerAuthorizationUser(RoleName::ADMIN, RoleName::FACULTY);
    $assignedCourse = facultyFirmManagerAuthorizationCourse(['name' => 'Assigned Multi Role Firm Course']);
    $unassignedCourse = facultyFirmManagerAuthorizationCourse(['name' => 'Unassigned Multi Role Firm Course']);
    facultyFirmManagerAuthorizationAssign($assignedCourse, $user, 'co');

    $this->actingAs($user)
        ->get(route('faculty.courses.firms', $assignedCourse))
        ->assertOk()
        ->assertSee('Assigned Multi Role Firm Course');

    $this->actingAs($user)
        ->get(route('faculty.courses.firms', $unassignedCourse))
        ->assertForbidden();
});
