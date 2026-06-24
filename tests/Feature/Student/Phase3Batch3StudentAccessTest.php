<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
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

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function batch3StudentAccessUser(array $attributes = [], RoleName ...$roles): User
{
    $user = User::factory()->create($attributes);

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function batch3StudentAccessScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function batch3StudentAccessCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => batch3StudentAccessScenario()->id,
        'name' => 'Batch 3 Student Course',
        'state' => CourseState::DEPLOYED_TO_STUDENTS,
        'deployed_to_students_at' => now(),
    ], $attributes));
}

function batch3StudentAccessAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function batch3StudentAccessAssignedEnrollment(Course $course, Firm $firm, User $student): Enrollment
{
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

it('renders deployed student dashboard data scoped to the authenticated student enrollment', function () {
    $faculty = batch3StudentAccessUser(['name' => 'Professor Student Access'], RoleName::FACULTY);
    $studentA = batch3StudentAccessUser(['name' => 'Student A', 'email' => 'a@example.edu'], RoleName::STUDENT);
    $studentB = batch3StudentAccessUser(['name' => 'Student B Same Firm', 'email' => 'b@example.edu'], RoleName::STUDENT);
    $studentC = batch3StudentAccessUser(['name' => 'Student C Other Firm', 'email' => 'c@example.edu'], RoleName::STUDENT);
    $removedStudent = batch3StudentAccessUser(['name' => 'Removed Member', 'email' => 'removed@example.edu'], RoleName::STUDENT);
    $course = batch3StudentAccessCourse(['name' => 'Visible Deployed Course']);
    batch3StudentAccessAssignFaculty($course, $faculty);
    $firmA = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Visible Firm']);
    $firmB = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Hidden Firm']);
    batch3StudentAccessAssignedEnrollment($course, $firmA, $studentA);
    batch3StudentAccessAssignedEnrollment($course, $firmA, $studentB);
    batch3StudentAccessAssignedEnrollment($course, $firmB, $studentC);
    FirmTeamMember::factory()->for($firmA)->for($removedStudent)->create([
        'active' => false,
        'removed_at' => now(),
    ]);

    $unrelatedCourse = batch3StudentAccessCourse(['name' => 'Unrelated Course']);
    $unrelatedFirm = Firm::factory()->for($unrelatedCourse)->create(['firm_number' => 1, 'name' => 'Unrelated Firm']);

    $this->actingAs($studentA)
        ->get('/student/dashboard?course_id='.$unrelatedCourse->id.'&firm_id='.$unrelatedFirm->id)
        ->assertOk()
        ->assertSee('Visible Deployed Course')
        ->assertSee($course->institution->name)
        ->assertSee('Professor Student Access')
        ->assertSee('Visible Firm')
        ->assertSee('Student A')
        ->assertSee('Student B Same Firm')
        ->assertSee(CourseState::DEPLOYED_TO_STUDENTS->value)
        ->assertSee('Current Quarter Decisions')
        ->assertSee('Waiting for faculty to open the next quarter.')
        ->assertDontSee('Hidden Firm')
        ->assertDontSee('Student C Other Firm')
        ->assertDontSee('Removed Member')
        ->assertDontSee('Unrelated Course')
        ->assertDontSee('Unrelated Firm');

    $this->actingAs($studentA)
        ->get('/student/holding')
        ->assertRedirect(route('student.dashboard', absolute: false));
});

it('keeps student A from seeing student B firm unless they share the same firm', function () {
    $studentA = batch3StudentAccessUser(['name' => 'Access Student A'], RoleName::STUDENT);
    $studentB = batch3StudentAccessUser(['name' => 'Access Student B'], RoleName::STUDENT);
    $course = batch3StudentAccessCourse(['name' => 'Shared Access Course']);
    $firmA = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Access Firm A']);
    $firmB = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Access Firm B']);
    batch3StudentAccessAssignedEnrollment($course, $firmA, $studentA);
    batch3StudentAccessAssignedEnrollment($course, $firmB, $studentB);

    $this->actingAs($studentA)
        ->get('/student/dashboard')
        ->assertOk()
        ->assertSee('Access Firm A')
        ->assertDontSee('Access Firm B')
        ->assertDontSee('Access Student B');

    $studentBEnrollment = Enrollment::query()->where('user_id', $studentB->id)->firstOrFail();
    FirmTeamMember::query()->where('user_id', $studentB->id)->delete();
    $studentBEnrollment->forceFill([
        'assigned_to_firm_id' => $firmA->id,
        'assigned_at' => now(),
    ])->save();
    FirmTeamMember::factory()->for($firmA)->for($studentB)->create(['active' => true, 'removed_at' => null]);

    $this->actingAs($studentA)
        ->get('/student/dashboard')
        ->assertOk()
        ->assertSee('Access Firm A')
        ->assertSee('Access Student B')
        ->assertDontSee('Access Firm B');
});

