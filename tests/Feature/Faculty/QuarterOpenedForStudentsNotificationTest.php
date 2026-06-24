<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Scenario;
use App\Models\User;
use App\Notifications\QuarterOpenedForStudents;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function quarterOpenedNotificationUser(RoleName $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

function quarterOpenedNotificationCourse(array $attributes = []): Course
{
    $scenario = Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();

    return Course::factory()->create(array_merge([
        'scenario_id' => $scenario->id,
        'name' => 'Quarter Launch Lab',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function quarterOpenedNotificationQuarter(Course $course, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::OPEN,
    ]);
}

it('supports queued database and mail notification channels', function () {
    Notification::fake();

    $student = quarterOpenedNotificationUser(RoleName::STUDENT);
    $faculty = quarterOpenedNotificationUser(RoleName::FACULTY);
    $course = quarterOpenedNotificationCourse();
    $quarter = quarterOpenedNotificationQuarter($course, 2);
    $notification = new QuarterOpenedForStudents($course, $quarter, 'batch-001', $faculty);

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via($student))->toBe(['database', 'mail']);

    $student->notify($notification);

    Notification::assertSentTo(
        $student,
        QuarterOpenedForStudents::class,
        fn (QuarterOpenedForStudents $sentNotification, array $channels): bool => $sentNotification->course->is($course)
            && $sentNotification->quarter->is($quarter)
            && in_array('database', $channels, true)
            && in_array('mail', $channels, true)
    );
});

it('builds the required mail content with the decision workspace URL', function () {
    config([
        'flexee.invitation_scheme' => 'http',
        'flexee.invitation_base_domain' => 'flexee.test',
    ]);

    $student = quarterOpenedNotificationUser(RoleName::STUDENT, ['name' => 'Decision Student']);
    $faculty = quarterOpenedNotificationUser(RoleName::FACULTY, ['name' => 'Professor Chen']);
    $course = quarterOpenedNotificationCourse();
    $quarter = quarterOpenedNotificationQuarter($course, 3);

    $notification = new QuarterOpenedForStudents($course, $quarter, 'batch-002', $faculty);
    $mail = $notification->toMail($student);
    $mailContent = implode("\n", $mail->introLines + $mail->outroLines);

    expect($mail->subject)->toBe('Quarter 3 is now open for decisions in Quarter Launch Lab')
        ->and($mailContent)->toContain($course->institution->name)
        ->and($mailContent)->toContain('Quarter Launch Lab')
        ->and($mailContent)->toContain('Quarter: 3')
        ->and($mailContent)->toContain('Professor Chen')
        ->and($mailContent)->toContain('complete the enabled decisions')
        ->and($mail->actionUrl)->toBe("http://cf.flexee.test/student/courses/{$course->id}/quarters/{$quarter->id}/decisions")
        ->and($mailContent)->toContain("http://cf.flexee.test/student/courses/{$course->id}/quarters/{$quarter->id}/decisions");
});

it('builds the required database payload', function () {
    config([
        'flexee.invitation_scheme' => 'https',
        'flexee.invitation_base_domain' => 'flexee.org',
    ]);

    $student = quarterOpenedNotificationUser(RoleName::STUDENT);
    $faculty = quarterOpenedNotificationUser(RoleName::FACULTY);
    $course = quarterOpenedNotificationCourse();
    $quarter = quarterOpenedNotificationQuarter($course, 4);
    $payload = (new QuarterOpenedForStudents($course, $quarter, 'batch-003', $faculty))->toDatabase($student);

    expect($payload)->toMatchArray([
        'course_id' => $course->id,
        'quarter_id' => $quarter->id,
        'quarter_number' => 4,
        'message' => 'Quarter 4 is now open for decisions in Quarter Launch Lab.',
        'target_url' => "https://cf.flexee.org/student/courses/{$course->id}/quarters/{$quarter->id}/decisions",
        'batch_id' => 'batch-003',
    ]);
});