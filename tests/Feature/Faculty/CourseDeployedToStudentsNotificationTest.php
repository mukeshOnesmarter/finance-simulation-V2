<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use App\Notifications\CourseDeployedToStudents;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function deployedToStudentsNotificationUser(RoleName $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

function deployedToStudentsNotificationCourse(array $attributes = []): Course
{
    $scenario = Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();

    return Course::factory()->create(array_merge([
        'scenario_id' => $scenario->id,
        'name' => 'Student Ready Finance Lab',
        'state' => CourseState::FACULTY_GROUPS_FORMED,
    ], $attributes));
}

function deployedToStudentsNotificationFirm(Course $course): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'North Star Capital',
    ]);
}

it('supports queued database and mail notification channels', function () {
    Notification::fake();

    $student = deployedToStudentsNotificationUser(RoleName::STUDENT);
    $faculty = deployedToStudentsNotificationUser(RoleName::FACULTY);
    $course = deployedToStudentsNotificationCourse();
    $firm = deployedToStudentsNotificationFirm($course);
    $notification = new CourseDeployedToStudents($course, $firm, 'batch-001', $faculty);

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via($student))->toBe(['database', 'mail']);

    $student->notify($notification);

    Notification::assertSentTo(
        $student,
        CourseDeployedToStudents::class,
        fn (CourseDeployedToStudents $sentNotification, array $channels): bool => $sentNotification->course->is($course)
            && $sentNotification->firm->is($firm)
            && in_array('database', $channels, true)
            && in_array('mail', $channels, true)
    );
});

it('builds the required mail content with active team members and dashboard URL', function () {
    config([
        'flexee.invitation_scheme' => 'http',
        'flexee.invitation_base_domain' => 'flexee.test',
    ]);

    $student = deployedToStudentsNotificationUser(RoleName::STUDENT, ['name' => 'Student One']);
    $faculty = deployedToStudentsNotificationUser(RoleName::FACULTY, ['name' => 'Professor Rivera']);
    $course = deployedToStudentsNotificationCourse();
    $firm = deployedToStudentsNotificationFirm($course);
    $activeMember = deployedToStudentsNotificationUser(RoleName::STUDENT, ['name' => 'Active Teammate']);
    $removedMember = deployedToStudentsNotificationUser(RoleName::STUDENT, ['name' => 'Removed Teammate']);

    FirmTeamMember::factory()->for($firm)->for($activeMember)->create(['active' => true, 'removed_at' => null]);
    FirmTeamMember::factory()->for($firm)->for($removedMember)->create(['active' => false, 'removed_at' => now()]);

    $mail = (new CourseDeployedToStudents($course, $firm, 'batch-002', $faculty))->toMail($student);
    $mailContent = implode("\n", $mail->introLines + $mail->outroLines);

    expect($mail->subject)->toBe('Your FLEXEE course is ready')
        ->and($mailContent)->toContain($course->institution->name)
        ->and($mailContent)->toContain('Student Ready Finance Lab')
        ->and($mailContent)->toContain('Professor Rivera')
        ->and($mailContent)->toContain('North Star Capital')
        ->and($mailContent)->toContain('Active Teammate')
        ->and($mailContent)->not->toContain('Removed Teammate')
        ->and($mail->actionUrl)->toBe('http://cf.flexee.test/student/dashboard')
        ->and($mailContent)->toContain('http://cf.flexee.test/student/dashboard');
});

it('uses loaded firm team members without querying for names', function () {
    $student = deployedToStudentsNotificationUser(RoleName::STUDENT, ['name' => 'Student One']);
    $faculty = deployedToStudentsNotificationUser(RoleName::FACULTY, ['name' => 'Professor Rivera']);
    $course = deployedToStudentsNotificationCourse();
    $firm = deployedToStudentsNotificationFirm($course);
    $activeMember = deployedToStudentsNotificationUser(RoleName::STUDENT, ['name' => 'Loaded Active Teammate']);
    $removedMember = deployedToStudentsNotificationUser(RoleName::STUDENT, ['name' => 'Loaded Removed Teammate']);
    $inactiveMember = deployedToStudentsNotificationUser(RoleName::STUDENT, ['name' => 'Loaded Inactive Teammate']);

    FirmTeamMember::factory()->for($firm)->for($activeMember)->create(['active' => true, 'removed_at' => null]);
    FirmTeamMember::factory()->for($firm)->for($removedMember)->create(['active' => true, 'removed_at' => now()]);
    FirmTeamMember::factory()->for($firm)->for($inactiveMember)->create(['active' => false, 'removed_at' => null]);

    $course->loadMissing(['institution', 'scenario.product']);
    $firm->load('teamMembers.user');

    DB::flushQueryLog();
    DB::enableQueryLog();

    $mail = (new CourseDeployedToStudents($course, $firm, 'batch-loaded', $faculty))->toMail($student);

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $mailContent = implode("\n", $mail->introLines + $mail->outroLines);

    expect($mailContent)->toContain('Loaded Active Teammate')
        ->and($mailContent)->not->toContain('Loaded Removed Teammate')
        ->and($mailContent)->not->toContain('Loaded Inactive Teammate')
        ->and($queries)->toBeEmpty();
});

it('handles firms without active team members gracefully', function () {
    $student = deployedToStudentsNotificationUser(RoleName::STUDENT);
    $faculty = deployedToStudentsNotificationUser(RoleName::FACULTY, ['name' => 'Professor Rivera']);
    $course = deployedToStudentsNotificationCourse();
    $firm = deployedToStudentsNotificationFirm($course);

    $mail = (new CourseDeployedToStudents($course, $firm, 'batch-003', $faculty))->toMail($student);
    $mailContent = implode("\n", $mail->introLines + $mail->outroLines);

    expect($mailContent)->toContain('No active team members are listed yet.');
});

it('generates local and production style dashboard URLs from flexee config', function () {
    $faculty = deployedToStudentsNotificationUser(RoleName::FACULTY);
    $course = deployedToStudentsNotificationCourse();
    $firm = deployedToStudentsNotificationFirm($course);

    config([
        'flexee.invitation_scheme' => 'http',
        'flexee.invitation_base_domain' => 'flexee.test',
    ]);

    expect((new CourseDeployedToStudents($course, $firm, 'batch-004', $faculty))->studentDashboardUrl())
        ->toBe('http://cf.flexee.test/student/dashboard');

    config([
        'flexee.invitation_scheme' => 'https',
        'flexee.invitation_base_domain' => 'flexee.org',
    ]);

    expect((new CourseDeployedToStudents($course, $firm, 'batch-005', $faculty))->studentDashboardUrl())
        ->toBe('https://cf.flexee.org/student/dashboard');
});

it('builds the required database payload', function () {
    config([
        'flexee.invitation_scheme' => 'http',
        'flexee.invitation_base_domain' => 'flexee.test',
    ]);

    $student = deployedToStudentsNotificationUser(RoleName::STUDENT);
    $faculty = deployedToStudentsNotificationUser(RoleName::FACULTY);
    $course = deployedToStudentsNotificationCourse();
    $firm = deployedToStudentsNotificationFirm($course);
    $payload = (new CourseDeployedToStudents($course, $firm, 'batch-006', $faculty))->toDatabase($student);

    expect($payload)->toMatchArray([
        'course_id' => $course->id,
        'course_name' => 'Student Ready Finance Lab',
        'firm_id' => $firm->id,
        'firm_name' => 'North Star Capital',
        'message' => 'Your FLEXEE course Student Ready Finance Lab is ready.',
        'target_url' => 'http://cf.flexee.test/student/dashboard',
        'batch_id' => 'batch-006',
    ]);
});

it('does not deploy courses change state or create student workflow records', function () {
    Notification::fake();

    $student = deployedToStudentsNotificationUser(RoleName::STUDENT);
    $faculty = deployedToStudentsNotificationUser(RoleName::FACULTY);
    $course = deployedToStudentsNotificationCourse([
        'state' => CourseState::FACULTY_GROUPS_FORMED,
        'deployed_to_students_at' => null,
    ]);
    $firm = deployedToStudentsNotificationFirm($course);

    $student->notify(new CourseDeployedToStudents($course, $firm, 'batch-007', $faculty));

    expect($course->refresh()->state)->toBe(CourseState::FACULTY_GROUPS_FORMED)
        ->and($course->deployed_to_students_at)->toBeNull();
});

