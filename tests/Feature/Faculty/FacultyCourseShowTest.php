<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CourseShow;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Firm;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function facultyCourseShowUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyCourseShowScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function facultyCourseShowCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => facultyCourseShowScenario()->id,
        'name' => 'Faculty Detail Lab',
        'state' => CourseState::DEPLOYED_TO_FACULTY,
        'session_code' => '87654321',
        'join_code' => 'FacultyJoin1',
        'num_quarters' => 2,
        'num_firms' => 2,
        'industry_config' => [],
    ], $attributes));
}

function assignFacultyCourseShow(Course $course, User $faculty, string $role = 'primary'): void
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

function addFacultyCourseShowConfiguration(Course $course): void
{
    CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'start_date' => '2026-10-01',
        'end_date' => '2026-10-10',
        'decision_deadline_at' => '2026-10-08 17:00:00',
        'certification_deadline_at' => '2026-10-09 17:00:00',
    ]);

    ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->orderBy('sort_order')
        ->take(2)
        ->get()
        ->each(fn (ScenarioDecisionCategory $category) => CourseQuarterDecisionEnabled::query()->create([
            'course_id' => $course->id,
            'quarter_number' => 1,
            'scenario_decision_category_id' => $category->id,
            'enabled' => true,
            'read_only' => false,
        ]));
}

it('allows assigned primary and co faculty to view course detail', function () {
    $primary = facultyCourseShowUser(RoleName::FACULTY);
    $coFaculty = facultyCourseShowUser(RoleName::FACULTY);
    $course = facultyCourseShowCourse();
    assignFacultyCourseShow($course, $primary, 'primary');
    assignFacultyCourseShow($course, $coFaculty, 'co');

    $this->actingAs($primary)
        ->get(route('faculty.courses.show', $course))
        ->assertOk()
        ->assertSee('Faculty Detail Lab')
        ->assertSee('Your faculty role')
        ->assertSee('primary');

    $this->actingAs($coFaculty)
        ->get(route('faculty.courses.show', $course))
        ->assertOk()
        ->assertSee('Faculty Detail Lab')
        ->assertSee('co');
});

it('blocks unassigned faculty students and admin only users', function () {
    $course = facultyCourseShowCourse();

    $this->actingAs(facultyCourseShowUser(RoleName::FACULTY))
        ->get(route('faculty.courses.show', $course))
        ->assertForbidden();

    $this->actingAs(facultyCourseShowUser(RoleName::STUDENT))
        ->get(route('faculty.courses.show', $course))
        ->assertForbidden();

    $this->actingAs(facultyCourseShowUser(RoleName::ADMIN))
        ->get(route('faculty.courses.show', $course))
        ->assertForbidden();
});

it('allows an assigned multi-role admin faculty user to view course detail', function () {
    $user = facultyCourseShowUser(RoleName::ADMIN, RoleName::FACULTY);
    $course = facultyCourseShowCourse();
    assignFacultyCourseShow($course, $user, 'primary');

    $this->actingAs($user)
        ->get(route('faculty.courses.show', $course))
        ->assertOk()
        ->assertSee('Faculty Detail Lab');
});

it('renders a partial course safely', function () {
    $faculty = facultyCourseShowUser(RoleName::FACULTY);
    $course = facultyCourseShowCourse([
        'state' => CourseState::CREATED,
        'industry_config' => [],
        'deployed_to_faculty_at' => null,
    ]);
    assignFacultyCourseShow($course, $faculty, 'primary');

    Livewire::actingAs($faculty)
        ->test(CourseShow::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Faculty Detail Lab')
        ->assertSee('No quarter schedule configured yet.')
        ->assertSee('No decision enablement configured yet.')
        ->assertSee('No industry configuration saved yet.')
        ->assertSee('No firms have been created for this course.')
        ->assertSee('Awaiting Admin Setup');
});

it('renders deployed course configuration and firms', function () {
    $faculty = facultyCourseShowUser(RoleName::FACULTY, RoleName::ADMIN);
    $coFaculty = facultyCourseShowUser(RoleName::FACULTY);
    $course = facultyCourseShowCourse([
        'name' => 'Configured Faculty Detail',
        'state' => CourseState::DEPLOYED_TO_FACULTY,
        'industry_config' => ['gdp_growth' => 5.0, 'demand_profile' => 'stable_growth'],
        'deployed_to_faculty_at' => '2026-11-01 10:00:00',
    ]);
    assignFacultyCourseShow($course, $faculty, 'primary');
    assignFacultyCourseShow($course, $coFaculty, 'co');
    addFacultyCourseShowConfiguration($course);
    Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Firm 1']);

    Livewire::actingAs($faculty)
        ->test(CourseShow::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Configured Faculty Detail')
        ->assertSee($course->institution->name)
        ->assertSee('CF Manufacturing')
        ->assertSee(CourseState::DEPLOYED_TO_FACULTY->value)
        ->assertSee('Faculty assignments')
        ->assertSee($faculty->email)
        ->assertSee($coFaculty->email)
        ->assertSee('Q1')
        ->assertSee('2026-10-01')
        ->assertSee('2 enabled / 2 categories')
        ->assertSee('gdp_growth')
        ->assertSee('stable_growth')
        ->assertSee('Firm 1')
        ->assertSee('2026-11-01 10:00')
        ->assertSee('Begin Invitations')
        ->assertSee('Enrollment management arrives in Phase 3 Batch 2.')
        ->assertSee('Student progress arrives after student workflows exist.');
});

it('links faculty course names from the course list to detail', function () {
    $faculty = facultyCourseShowUser(RoleName::FACULTY);
    $course = facultyCourseShowCourse(['name' => 'Linked Faculty Course']);
    assignFacultyCourseShow($course, $faculty, 'primary');

    $this->actingAs($faculty)
        ->get(route('faculty.courses.index'))
        ->assertOk()
        ->assertSee(route('faculty.courses.show', $course), false)
        ->assertSee('Linked Faculty Course');
});

it('creates no invitation firm deploy student or engine side effects', function () {
    $faculty = facultyCourseShowUser(RoleName::FACULTY);
    $course = facultyCourseShowCourse();
    assignFacultyCourseShow($course, $faculty, 'primary');

    Livewire::actingAs($faculty)
        ->test(CourseShow::class, ['course' => $course])
        ->assertOk();

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(Invitation::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(DB::table('engine_results')->count())->toBe(0);
});
