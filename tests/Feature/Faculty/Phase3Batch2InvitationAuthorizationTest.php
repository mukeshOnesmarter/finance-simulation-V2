<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\Invitations\InvitationManager;
use App\Mail\StudentInvitation;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Enrollment;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase3Batch2AuthorizationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase3Batch2AuthorizationCourse(string $name): Course
{
    $scenario = Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();

    return Course::factory()->create([
        'scenario_id' => $scenario->id,
        'name' => $name,
        'state' => CourseState::DEPLOYED_TO_FACULTY,
        'deployed_to_faculty_at' => now(),
    ]);
}

function phase3Batch2AuthorizationAssign(Course $course, User $faculty, string $role = 'primary'): void
{
    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => $role,
        'added_at' => now(),
    ]);
}

it('denies unassigned faculty students and admin-only users from the invitation manager', function (RoleName $role) {
    $user = phase3Batch2AuthorizationUser($role);
    $course = phase3Batch2AuthorizationCourse('Restricted Invitation Course');

    $this->actingAs($user)
        ->get(route('faculty.courses.invitations', $course))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('allows assigned co-faculty and assigned multi-role faculty to send invitations', function () {
    Mail::fake();

    $coFaculty = phase3Batch2AuthorizationUser(RoleName::FACULTY);
    $multiRole = phase3Batch2AuthorizationUser(RoleName::ADMIN, RoleName::FACULTY);
    $coCourse = phase3Batch2AuthorizationCourse('Co Faculty Course');
    $multiRoleCourse = phase3Batch2AuthorizationCourse('Multi Role Course');
    phase3Batch2AuthorizationAssign($coCourse, $coFaculty, 'co');
    phase3Batch2AuthorizationAssign($multiRoleCourse, $multiRole, 'co');

    Livewire::actingAs($coFaculty)
        ->test(InvitationManager::class, ['course' => $coCourse])
        ->set('email', 'co.student@example.edu')
        ->call('sendInvitation')
        ->assertHasNoErrors();

    Livewire::actingAs($multiRole)
        ->test(InvitationManager::class, ['course' => $multiRoleCourse])
        ->set('email', 'multi.student@example.edu')
        ->call('sendInvitation')
        ->assertHasNoErrors();

    expect(Invitation::query()->where('course_id', $coCourse->id)->where('email', 'co.student@example.edu')->exists())->toBeTrue()
        ->and(Invitation::query()->where('course_id', $multiRoleCourse->id)->where('email', 'multi.student@example.edu')->exists())->toBeTrue()
        ->and(Enrollment::query()->where('course_id', $coCourse->id)->count())->toBe(1)
        ->and(Enrollment::query()->where('course_id', $multiRoleCourse->id)->count())->toBe(1);

    Mail::assertQueued(StudentInvitation::class, 2);
});

it('scopes faculty invitation workflows to assigned courses only', function () {
    Mail::fake();

    $facultyA = phase3Batch2AuthorizationUser(RoleName::FACULTY);
    $facultyB = phase3Batch2AuthorizationUser(RoleName::FACULTY);
    $courseA = phase3Batch2AuthorizationCourse('Course A Invitation Workflow');
    $courseB = phase3Batch2AuthorizationCourse('Course B Invitation Workflow');
    phase3Batch2AuthorizationAssign($courseA, $facultyA);
    phase3Batch2AuthorizationAssign($courseB, $facultyB);
    Invitation::factory()->forCourse($courseB)->sentBy($facultyB)->create([
        'email' => 'course-b-only@example.edu',
    ]);

    Livewire::actingAs($facultyA)
        ->test(InvitationManager::class, ['course' => $courseA])
        ->assertDontSee('course-b-only@example.edu')
        ->set('email', 'course-a-only@example.edu')
        ->call('sendInvitation')
        ->assertHasNoErrors();

    $this->actingAs($facultyA)
        ->get(route('faculty.courses.invitations', $courseB))
        ->assertForbidden();

    expect(Invitation::query()->where('course_id', $courseA->id)->where('email', 'course-a-only@example.edu')->exists())->toBeTrue()
        ->and(Invitation::query()->where('course_id', $courseB->id)->where('email', 'course-a-only@example.edu')->exists())->toBeFalse();
});
