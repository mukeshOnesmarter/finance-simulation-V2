<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Dashboard;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function studentDashboardAuthUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentDashboardAuthAssignedEnrollment(User $student): Enrollment
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    $scenario = Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();

    $course = Course::factory()->create([
        'scenario_id' => $scenario->id,
        'name' => 'Student Dashboard Course',
        'state' => CourseState::DEPLOYED_TO_STUDENTS,
    ]);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Student Firm']);

    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);

    FirmTeamMember::factory()->for($firm)->for($student)->create([
        'active' => true,
        'removed_at' => null,
    ]);

    return $enrollment;
}

it('redirects unauthenticated users to login', function () {
    $this->get('/student/dashboard')->assertRedirect('/login');
});

it('denies faculty-only and admin-only users', function (RoleName $role) {
    $user = studentDashboardAuthUser($role);

    $this->actingAs($user)
        ->get('/student/dashboard')
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::ADMIN,
]);

it('allows a multi-role admin student user with an assigned enrollment', function () {
    $student = studentDashboardAuthUser(RoleName::ADMIN, RoleName::STUDENT);
    studentDashboardAuthAssignedEnrollment($student);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Student Dashboard Course');
});
