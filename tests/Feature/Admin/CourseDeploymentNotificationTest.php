<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Events\CourseDeployedToFacultyBroadcast;
use App\Models\Course;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\User;
use App\Notifications\CourseDeployedToFaculty;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function deploymentNotificationFaculty(): User
{
    $user = User::factory()->create([
        'name' => 'Dr. Faculty',
        'email' => 'faculty@example.com',
    ]);
    $user->assignRole(RoleName::FACULTY->value);

    return $user;
}

function deploymentNotificationCourse(array $attributes = []): Course
{
    $scenario = Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();

    return Course::factory()->create(array_merge([
        'scenario_id' => $scenario->id,
        'name' => 'Spring Finance Lab',
        'session_code' => '12345678',
        'join_code' => 'JoinCode1234',
        'state' => CourseState::FACULTY_ASSIGNED,
    ], $attributes));
}

it('uses database and mail notification channels without sending real mail', function () {
    Notification::fake();

    $faculty = deploymentNotificationFaculty();
    $course = deploymentNotificationCourse();
    $notification = new CourseDeployedToFaculty($course);

    expect($notification->via($faculty))->toBe(['database', 'mail']);

    $faculty->notify($notification);

    Notification::assertSentTo(
        $faculty,
        CourseDeployedToFaculty::class,
        fn (CourseDeployedToFaculty $sentNotification, array $channels): bool => $sentNotification->course->is($course)
            && in_array('database', $channels, true)
            && in_array('mail', $channels, true)
    );
});

it('builds the required database notification payload', function () {
    $faculty = deploymentNotificationFaculty();
    $course = deploymentNotificationCourse();
    $payload = (new CourseDeployedToFaculty($course))->toDatabase($faculty);

    expect($payload)->toMatchArray([
        'course_id' => $course->id,
        'course_name' => 'Spring Finance Lab',
        'institution' => $course->institution->name,
        'scenario' => 'CF Manufacturing',
        'session_code' => '12345678',
        'join_code' => 'JoinCode1234',
        'message' => 'Your FLEXEE course Spring Finance Lab has been deployed.',
        'target_url' => route('faculty.courses.index'),
    ]);
});

it('builds the required markdown mail message', function () {
    $faculty = deploymentNotificationFaculty();
    $course = deploymentNotificationCourse();
    $mail = (new CourseDeployedToFaculty($course))->toMail($faculty);
    $mailContent = implode('\n', $mail->introLines + $mail->outroLines);

    expect($mail->subject)->toBe('Your FLEXEE course has been deployed')
        ->and($mail->greeting)->toBe('Hello Dr. Faculty,')
        ->and($mailContent)->toContain('Spring Finance Lab')
        ->and($mailContent)->toContain($course->institution->name)
        ->and($mailContent)->toContain('CF Manufacturing')
        ->and($mailContent)->toContain('12345678')
        ->and($mailContent)->toContain('JoinCode1234')
        ->and($mailContent)->toContain('faculty will invite students and form firms')
        ->and($mail->actionText)->toBe('Open Faculty Courses');
});

it('uses the faculty courses route once the faculty shell is available', function () {
    $faculty = deploymentNotificationFaculty();
    $course = deploymentNotificationCourse();
    $mail = (new CourseDeployedToFaculty($course))->toMail($faculty);
    $payload = (new CourseDeployedToFaculty($course))->toDatabase($faculty);

    expect(Route::has('faculty.courses.index'))->toBeTrue()
        ->and($mail->actionUrl)->toBe(route('faculty.courses.index'))
        ->and($payload['target_url'])->toBe(route('faculty.courses.index'));
});

it('exposes broadcast payload on a private user-specific channel', function () {
    $faculty = deploymentNotificationFaculty();
    $course = deploymentNotificationCourse();
    $event = new CourseDeployedToFacultyBroadcast($course, $faculty);
    $channel = $event->broadcastOn();

    expect($channel)->toBeInstanceOf(PrivateChannel::class)
        ->and($channel->name)->toBe('private-users.'.$faculty->id)
        ->and($event->broadcastAs())->toBe('course.deployed_to_faculty')
        ->and($event->broadcastWith())->toBe([
            'course_id' => $course->id,
            'faculty_user_id' => $faculty->id,
            'message' => 'Your FLEXEE course Spring Finance Lab has been deployed.',
        ]);
});

it('can fake the companion broadcast event for future Reverb consumption', function () {
    Event::fake();

    $faculty = deploymentNotificationFaculty();
    $course = deploymentNotificationCourse();

    CourseDeployedToFacultyBroadcast::dispatch($course, $faculty);

    Event::assertDispatched(
        CourseDeployedToFacultyBroadcast::class,
        fn (CourseDeployedToFacultyBroadcast $event): bool => $event->course->is($course)
            && $event->facultyUser->is($faculty)
            && $event->broadcastWith()['message'] === 'Your FLEXEE course Spring Finance Lab has been deployed.'
    );
});

it('does not change course state or create firms', function () {
    Notification::fake();
    Event::fake();

    $faculty = deploymentNotificationFaculty();
    $course = deploymentNotificationCourse([
        'state' => CourseState::FACULTY_ASSIGNED,
        'deployed_to_faculty_at' => null,
    ]);

    $faculty->notify(new CourseDeployedToFaculty($course));
    CourseDeployedToFacultyBroadcast::dispatch($course, $faculty);

    expect($course->refresh()->state)->toBe(CourseState::FACULTY_ASSIGNED)
        ->and($course->deployed_to_faculty_at)->toBeNull()
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(0);
});




