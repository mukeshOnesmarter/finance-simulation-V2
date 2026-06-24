<?php

use App\Enums\RoleName;
use App\Livewire\Faculty\Notifications\NotificationInbox;
use App\Models\Course;
use App\Models\Firm;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\User;
use App\Notifications\CourseDeployedToFaculty;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function facultyNotificationInboxUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyNotificationInboxScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyNotificationInboxCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyNotificationInboxScenario()->id,
        'name' => 'Faculty Inbox Course',
        'session_code' => '11223344',
        'join_code' => 'InboxJoin123',
    ], $attributes));
}

function facultyNotificationInboxNotification(
    User $user,
    string $message,
    ?Course $course = null,
    int $minutesAgo = 0,
    bool $read = false,
    array $data = [],
): string {
    $id = (string) Str::uuid();
    $timestamp = now()->subMinutes($minutesAgo);
    $courseData = $course ? [
        'course_id' => $course->id,
        'course_name' => $course->name,
        'institution' => $course->institution?->name,
        'scenario' => $course->scenario?->name,
        'session_code' => $course->session_code,
        'join_code' => $course->join_code,
    ] : [];

    DB::table('notifications')->insert([
        'id' => $id,
        'type' => CourseDeployedToFaculty::class,
        'notifiable_type' => User::class,
        'notifiable_id' => $user->id,
        'data' => json_encode(array_merge($courseData, [
            'message' => $message,
            'target_url' => route('faculty.courses.index'),
        ], $data)),
        'read_at' => $read ? $timestamp : null,
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ]);

    return $id;
}

it('allows faculty and multi-role faculty users to access the inbox', function () {
    $faculty = facultyNotificationInboxUser(RoleName::FACULTY);
    $multiRole = facultyNotificationInboxUser(RoleName::ADMIN, RoleName::FACULTY);

    $this->actingAs($faculty)
        ->get(route('faculty.notifications.index'))
        ->assertOk()
        ->assertSee('Notification Inbox');

    $this->actingAs($multiRole)
        ->get(route('faculty.notifications.index'))
        ->assertOk()
        ->assertSee('Notification Inbox');
});

it('shows only the current faculty member notifications newest first', function () {
    $faculty = facultyNotificationInboxUser(RoleName::FACULTY);
    $otherFaculty = facultyNotificationInboxUser(RoleName::FACULTY);

    facultyNotificationInboxNotification($faculty, 'Older own notice', minutesAgo: 10);
    facultyNotificationInboxNotification($faculty, 'Newest own notice', minutesAgo: 1);
    facultyNotificationInboxNotification($otherFaculty, 'Other faculty notice', minutesAgo: 0);

    Livewire::actingAs($faculty)
        ->test(NotificationInbox::class)
        ->assertSeeInOrder(['Newest own notice', 'Older own notice'])
        ->assertDontSee('Other faculty notice');
});

it('paginates notifications at twenty five per page', function () {
    $faculty = facultyNotificationInboxUser(RoleName::FACULTY);

    foreach (range(1, 26) as $number) {
        facultyNotificationInboxNotification($faculty, "Inbox notice {$number}", minutesAgo: $number);
    }

    Livewire::actingAs($faculty)
        ->test(NotificationInbox::class)
        ->assertSee('Inbox notice 1')
        ->assertSee('Inbox notice 25')
        ->assertDontSee('Inbox notice 26');
});

it('renders read and unread status and marks individual notifications as read', function () {
    $faculty = facultyNotificationInboxUser(RoleName::FACULTY);
    $unreadId = facultyNotificationInboxNotification($faculty, 'Unread inbox notice');
    facultyNotificationInboxNotification($faculty, 'Read inbox notice', read: true);

    Livewire::actingAs($faculty)
        ->test(NotificationInbox::class)
        ->assertSee('Unread')
        ->assertSee('Read')
        ->call('markAsRead', $unreadId)
        ->assertSee('Read');

    expect(DB::table('notifications')->where('id', $unreadId)->value('read_at'))->not->toBeNull();
});

it('marks all unread notifications as read', function () {
    $faculty = facultyNotificationInboxUser(RoleName::FACULTY);
    facultyNotificationInboxNotification($faculty, 'Unread one');
    facultyNotificationInboxNotification($faculty, 'Unread two');

    Livewire::actingAs($faculty)
        ->test(NotificationInbox::class)
        ->call('markAllAsRead')
        ->assertDontSee('Mark read');

    expect($faculty->fresh()->unreadNotifications()->count())->toBe(0);
});

it('expands notification details with course deployment metadata', function () {
    $faculty = facultyNotificationInboxUser(RoleName::FACULTY);
    $course = facultyNotificationInboxCourse([
        'name' => 'Expanded Course',
        'session_code' => '55667788',
        'join_code' => 'ExpandedJoin',
    ]);
    $notificationId = facultyNotificationInboxNotification($faculty, 'Expanded course deployed', $course);

    Livewire::actingAs($faculty)
        ->test(NotificationInbox::class)
        ->assertSee('Expanded Course')
        ->assertDontSee('55667788')
        ->call('toggleDetails', $notificationId)
        ->assertSee('55667788')
        ->assertSee('ExpandedJoin')
        ->assertSee($course->institution->name)
        ->assertSee($course->scenario->name)
        ->call('toggleDetails', $notificationId)
        ->assertDontSee('55667788');
});

it('batch loads related course names and handles missing courses safely', function () {
    $faculty = facultyNotificationInboxUser(RoleName::FACULTY);
    $course = facultyNotificationInboxCourse(['name' => 'Batch Loaded Course']);

    facultyNotificationInboxNotification($faculty, 'Known course notice', $course);
    facultyNotificationInboxNotification($faculty, 'Missing course notice', data: [
        'course_id' => (string) Str::uuid(),
        'course_name' => 'Stale Course Name',
    ]);

    Livewire::actingAs($faculty)
        ->test(NotificationInbox::class)
        ->assertSee('Batch Loaded Course')
        ->assertSee('Course unavailable')
        ->assertDontSee('Stale Course Name');
});

it('creates no invitation firm deploy student or engine side effects', function () {
    $faculty = facultyNotificationInboxUser(RoleName::FACULTY);
    $course = facultyNotificationInboxCourse();
    facultyNotificationInboxNotification($faculty, 'Side effect check', $course);

    Livewire::actingAs($faculty)
        ->test(NotificationInbox::class)
        ->assertOk();

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(Invitation::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(DB::table('engine_results')->count())->toBe(0);
});


