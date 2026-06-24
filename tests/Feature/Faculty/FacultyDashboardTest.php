<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Dashboard;
use App\Models\Course;
use App\Models\Firm;
use App\Models\Invitation;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function facultyDashboardUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyDashboardCourseFor(User $faculty, array $attributes = []): Course
{
    $course = Course::factory()->create($attributes);
    $course->faculty()->attach($faculty->id, [
        'role' => 'primary',
        'added_at' => now(),
    ]);

    return $course->refresh();
}

function facultyDashboardNotification(User $user, string $message, int $minutesAgo = 0, bool $read = false): string
{
    $id = (string) Str::uuid();
    $timestamp = now()->subMinutes($minutesAgo);

    DB::table('notifications')->insert([
        'id' => $id,
        'type' => 'faculty-dashboard-test',
        'notifiable_type' => User::class,
        'notifiable_id' => $user->id,
        'data' => json_encode(['message' => $message]),
        'read_at' => $read ? $timestamp : null,
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ]);

    return $id;
}

it('loads the faculty dashboard for assigned faculty', function () {
    $faculty = facultyDashboardUser(RoleName::FACULTY);
    facultyDashboardCourseFor($faculty, ['name' => 'Assigned Course']);

    Livewire::actingAs($faculty)
        ->test(Dashboard::class)
        ->assertOk()
        ->assertSee('My Courses')
        ->assertSee('Recent Notifications')
        ->assertSee('Pending Actions')
        ->assertSee('Recent Activity')
        ->assertSee('Assigned courses')
        ->assertSee('1');
});

it('counts assigned courses only', function () {
    $faculty = facultyDashboardUser(RoleName::FACULTY);
    facultyDashboardCourseFor($faculty, ['name' => 'Assigned One']);
    facultyDashboardCourseFor($faculty, ['name' => 'Assigned Two']);
    Course::factory()->create(['name' => 'Unassigned Course']);

    Livewire::actingAs($faculty)
        ->test(Dashboard::class)
        ->assertSee('Assigned courses')
        ->assertSee('2')
        ->assertDontSee('Unassigned Course');
});

it('shows the latest five unread notifications only', function () {
    $faculty = facultyDashboardUser(RoleName::FACULTY);

    facultyDashboardNotification($faculty, 'Unread notification 6', 6);
    facultyDashboardNotification($faculty, 'Unread notification 5', 5);
    facultyDashboardNotification($faculty, 'Unread notification 4', 4);
    facultyDashboardNotification($faculty, 'Unread notification 3', 3);
    facultyDashboardNotification($faculty, 'Unread notification 2', 2);
    facultyDashboardNotification($faculty, 'Unread notification 1', 1);
    facultyDashboardNotification($faculty, 'Already read notification', 0, true);

    Livewire::actingAs($faculty)
        ->test(Dashboard::class)
        ->assertSee('Unread notification 1')
        ->assertSee('Unread notification 2')
        ->assertSee('Unread notification 3')
        ->assertSee('Unread notification 4')
        ->assertSee('Unread notification 5')
        ->assertDontSee('Unread notification 6')
        ->assertDontSee('Already read notification');
});

it('marks an individual dashboard notification as read', function () {
    $faculty = facultyDashboardUser(RoleName::FACULTY);
    $notificationId = facultyDashboardNotification($faculty, 'Read me');

    Livewire::actingAs($faculty)
        ->test(Dashboard::class)
        ->call('markNotificationAsRead', $notificationId)
        ->assertDontSee('Read me');

    expect(DB::table('notifications')->where('id', $notificationId)->value('read_at'))->not->toBeNull();
});

it('shows pending actions for actionable assigned course states only', function () {
    $faculty = facultyDashboardUser(RoleName::FACULTY);
    facultyDashboardCourseFor($faculty, ['name' => 'Setup Course', 'state' => CourseState::FACULTY_ASSIGNED]);
    facultyDashboardCourseFor($faculty, ['name' => 'Invitations Course', 'state' => CourseState::DEPLOYED_TO_FACULTY]);
    facultyDashboardCourseFor($faculty, ['name' => 'Groups Course', 'state' => CourseState::FACULTY_GROUPS_FORMED]);

    Livewire::actingAs($faculty)
        ->test(Dashboard::class)
        ->assertSee('Invitations Course')
        ->assertSee('Begin Invitations')
        ->assertSee('Groups Course')
        ->assertSee('Review Groups')
        ->assertSee('Open action')
        ->assertDontSee('Setup Course')
        ->assertDontSee('Awaiting Admin Setup');
});

it('shows recent activity for assigned courses only and handles null causers', function () {
    $faculty = facultyDashboardUser(RoleName::FACULTY);
    $assignedCourse = facultyDashboardCourseFor($faculty, ['name' => 'Assigned Activity Course']);
    $unassignedCourse = Course::factory()->create(['name' => 'Unassigned Activity Course']);

    activity('course_state')
        ->performedOn($assignedCourse)
        ->causedBy($faculty)
        ->log('assigned course activity');

    activity('course_state')
        ->performedOn($assignedCourse)
        ->log('system assigned course activity');

    activity('course_state')
        ->performedOn($unassignedCourse)
        ->log('unassigned course activity');

    Livewire::actingAs($faculty)
        ->test(Dashboard::class)
        ->assertSee('assigned course activity')
        ->assertSee($faculty->email)
        ->assertSee('system assigned course activity')
        ->assertSee('System')
        ->assertDontSee('unassigned course activity')
        ->assertDontSee('Unassigned Activity Course');
});

it('does not create invitation firm deploy student or engine side effects', function () {
    $faculty = facultyDashboardUser(RoleName::FACULTY);
    facultyDashboardCourseFor($faculty, ['state' => CourseState::DEPLOYED_TO_FACULTY]);

    Livewire::actingAs($faculty)
        ->test(Dashboard::class)
        ->assertOk();

    expect(Firm::query()->count())->toBe(0)
        ->and(Invitation::query()->count())->toBe(0)
        ->and(DB::table('engine_results')->count())->toBe(0);
});


