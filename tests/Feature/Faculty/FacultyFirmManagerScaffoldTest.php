<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\Firms\FirmManager;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\ScenarioParameter;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function facultyFirmManagerUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyFirmManagerScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyFirmManagerCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyFirmManagerScenario()->id,
        'name' => 'Faculty Firm Manager Course',
        'state' => CourseState::FACULTY_STUDENTS_INVITED,
        'num_firms' => 2,
    ], $attributes));
}

function facultyFirmManagerAssign(Course $course, User $faculty, string $role = 'primary'): void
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

it('renders course summary existing firms member counts names and empty firm indicators', function () {
    $faculty = facultyFirmManagerUser(RoleName::FACULTY);
    $course = facultyFirmManagerCourse();
    facultyFirmManagerAssign($course, $faculty);
    $firmWithMembers = Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'Alpha Firm',
    ]);
    $emptyFirm = Firm::factory()->for($course)->create([
        'firm_number' => 2,
        'name' => 'Beta Firm',
    ]);
    $studentOne = User::factory()->create(['name' => 'Ada Student', 'email' => 'ada@example.edu']);
    $studentTwo = User::factory()->create(['name' => 'Grace Student', 'email' => 'grace@example.edu']);
    $removedStudent = User::factory()->create(['name' => 'Removed Student']);

    FirmTeamMember::factory()->for($firmWithMembers)->for($studentOne)->create(['active' => true, 'removed_at' => null]);
    FirmTeamMember::factory()->for($firmWithMembers)->for($studentTwo)->create(['active' => true, 'removed_at' => null]);
    FirmTeamMember::factory()->for($firmWithMembers)->for($removedStudent)->create(['active' => false, 'removed_at' => now()]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->assertSee('Faculty Firm Manager Course')
        ->assertSee($course->state->value)
        ->assertSee($course->institution->name)
        ->assertSee($course->scenario->name)
        ->assertSee('Alpha Firm')
        ->assertSee('Beta Firm')
        ->assertSee('Ada Student')
        ->assertSee('Grace Student')
        ->assertDontSee('Removed Student')
        ->assertSee('2')
        ->assertSee('Empty firm');

    expect($emptyFirm->teamMembers()->count())->toBe(0);
});

it('renders unassigned enrolled students and handles null user ids safely', function () {
    $faculty = facultyFirmManagerUser(RoleName::FACULTY);
    $course = facultyFirmManagerCourse();
    facultyFirmManagerAssign($course, $faculty);
    $student = User::factory()->create(['name' => 'Unassigned Enrolled Student', 'email' => 'unassigned@example.edu']);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ENROLLED,
        'assigned_to_firm_id' => null,
    ]);
    Enrollment::factory()->forCourse($course)->create([
        'user_id' => null,
        'state' => EnrollmentState::ENROLLED,
        'assigned_to_firm_id' => null,
    ]);
    $assignedUser = User::factory()->create(['name' => 'Already Assigned Student']);
    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $assignedUser->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
    ]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->assertSee('Unassigned Enrolled Students')
        ->assertSee('Unassigned Enrolled Student')
        ->assertSee('unassigned@example.edu')
        ->assertSee('Pending student account')
        ->assertSee('No user linked yet')
        ->assertDontSee('Already Assigned Student');
});

it('renders soft firm size warnings only when scenario parameters exist', function () {
    $faculty = facultyFirmManagerUser(RoleName::FACULTY);
    $scenario = facultyFirmManagerScenario();
    $course = facultyFirmManagerCourse(['scenario_id' => $scenario->id]);
    facultyFirmManagerAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->assertDontSee('Firm Size Guidance')
        ->assertDontSee('recommended minimum firm size')
        ->assertDontSee('recommended maximum firm size');

    ScenarioParameter::query()->create([
        'scenario_id' => $scenario->id,
        'parameter_key' => 'min_firm_size',
        'parameter_value' => ['value' => 3],
        'data_type' => 'integer',
    ]);
    ScenarioParameter::query()->create([
        'scenario_id' => $scenario->id,
        'parameter_key' => 'max_firm_size',
        'parameter_value' => ['value' => 5],
        'data_type' => 'integer',
    ]);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course->fresh()])
        ->assertSee('Firm Size Guidance')
        ->assertSee('recommended minimum firm size is 3 students')
        ->assertSee('recommended maximum firm size is 5 students');
});

it('shows locked indication for faculty groups formed or later and placeholders without side effects', function () {
    Notification::fake();

    $faculty = facultyFirmManagerUser(RoleName::FACULTY);
    $course = facultyFirmManagerCourse(['state' => CourseState::FACULTY_GROUPS_FORMED]);
    facultyFirmManagerAssign($course, $faculty);
    $firmCount = Firm::query()->count();
    $memberCount = FirmTeamMember::query()->count();

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->assertSee('Read-only / locked')
        ->assertSee('Create firm form placeholder')
        ->assertSee('Member assignment is locked for this course state')
        ->assertSee('Firm assignments are locked and read-only')
        ->assertSee('Students will be notified that the course is now accessible. This action cannot be undone.')
        ->assertSee('Deploy to students');

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_GROUPS_FORMED)
        ->and(Firm::query()->count())->toBe($firmCount)
        ->and(FirmTeamMember::query()->count())->toBe($memberCount)
        ->and(DB::table('engine_results')->count())->toBe(0);

    Notification::assertNothingSent();
});

it('shows coming soon placeholders for faculty students invited state without running actions', function () {
    $faculty = facultyFirmManagerUser(RoleName::FACULTY);
    $course = facultyFirmManagerCourse(['state' => CourseState::FACULTY_STUDENTS_INVITED]);
    facultyFirmManagerAssign($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(FirmManager::class, ['course' => $course])
        ->assertSee('Available soon')
        ->assertSee('Create firm form placeholder')
        ->assertSee('Moves the selected enrollment to ASSIGNED and creates an active firm member record')
        ->assertSee('Lock firm assignments once every enrolled student has been assigned')
        ->assertSee('Lock firms')
        ->assertSee('Deploy-to-students becomes available after firm assignments are locked.');

    expect($course->fresh()->state)->toBe(CourseState::FACULTY_STUDENTS_INVITED)
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(FirmTeamMember::query()->count())->toBe(0);
});

it('links from faculty course detail to firms screen when course is ready for firm formation', function () {
    $faculty = facultyFirmManagerUser(RoleName::FACULTY);
    $readyCourse = facultyFirmManagerCourse([
        'name' => 'Ready Firm Link Course',
        'state' => CourseState::FACULTY_STUDENTS_INVITED,
    ]);
    $earlyCourse = facultyFirmManagerCourse([
        'name' => 'Early Firm Link Course',
        'state' => CourseState::DEPLOYED_TO_FACULTY,
    ]);
    facultyFirmManagerAssign($readyCourse, $faculty);
    facultyFirmManagerAssign($earlyCourse, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $readyCourse))
        ->assertOk()
        ->assertSee('Manage firms')
        ->assertSee(route('faculty.courses.firms', $readyCourse), false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $earlyCourse))
        ->assertOk()
        ->assertDontSee('Manage firms');
});




