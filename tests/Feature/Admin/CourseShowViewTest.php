<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Admin\Courses\CourseShow;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function courseShowUser(RoleName $role = RoleName::ADMIN, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

function courseShowScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function courseShowCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => courseShowScenario()->id,
        'name' => 'Course Detail Lab',
        'state' => CourseState::CREATED,
        'primary_faculty_user_id' => null,
        'session_code' => '12345678',
        'join_code' => 'DetailJoin12',
        'industry_config' => [],
        'num_quarters' => 2,
        'num_firms' => 2,
    ], $attributes));
}

function addCourseShowQuarter(Course $course, int $quarterNumber): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'start_date' => "2026-10-0{$quarterNumber}",
        'end_date' => "2026-10-1{$quarterNumber}",
        'decision_deadline_at' => "2026-10-1{$quarterNumber} 17:00:00",
        'certification_deadline_at' => "2026-10-1{$quarterNumber} 20:00:00",
    ]);
}

function addCourseShowDecisionEnablements(Course $course): void
{
    ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->orderBy('sort_order')
        ->take(2)
        ->get()
        ->each(function (ScenarioDecisionCategory $category) use ($course): void {
            foreach ([1, 2] as $quarterNumber) {
                CourseQuarterDecisionEnabled::query()->create([
                    'course_id' => $course->id,
                    'quarter_number' => $quarterNumber,
                    'scenario_decision_category_id' => $category->id,
                    'enabled' => true,
                    'read_only' => $quarterNumber === 2,
                ]);
            }
        });
}

function addCourseShowFaculty(Course $course): array
{
    $primary = courseShowUser(RoleName::FACULTY, [
        'name' => 'Primary Detail Faculty',
        'email' => 'primary.detail@example.com',
    ]);
    $coFaculty = courseShowUser(RoleName::FACULTY, [
        'name' => 'Co Detail Faculty',
        'email' => 'co.detail@example.com',
    ]);
    $admin = courseShowUser(RoleName::ADMIN);

    $course->forceFill(['primary_faculty_user_id' => $primary->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $primary->id,
        'role' => 'primary',
        'added_by_admin_id' => $admin->id,
        'added_at' => now(),
    ]);

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $coFaculty->id,
        'role' => 'co',
        'added_by_admin_id' => $admin->id,
        'added_at' => now(),
    ]);

    return [$primary, $coFaculty];
}

function addCourseShowFirms(Course $course): void
{
    foreach ([1, 2] as $firmNumber) {
        Firm::factory()->for($course)->create([
            'firm_number' => $firmNumber,
            'name' => 'Firm '.$firmNumber,
        ]);
    }
}

it('allows admins to view a partial created course safely', function () {
    $course = courseShowCourse(['name' => 'Bare Created Course']);

    $this->actingAs(courseShowUser(RoleName::ADMIN))
        ->get(route('admin.courses.show', $course))
        ->assertOk()
        ->assertSee('Bare Created Course')
        ->assertSee(CourseState::CREATED->value)
        ->assertSee('12345678')
        ->assertSee('DetailJoin12')
        ->assertSee('No quarter schedule configured yet.')
        ->assertSee('No decision enablement configured yet.')
        ->assertSee('No industry configuration saved yet.')
        ->assertSee('Not assigned')
        ->assertSee('No firms have been created for this course.')
        ->assertSee('No course activity recorded yet.');
});

it('allows admins to view a quarters configured course with empty later sections', function () {
    $course = courseShowCourse(['state' => CourseState::QUARTERS_CONFIGURED]);
    addCourseShowQuarter($course, 1);
    addCourseShowQuarter($course, 2);

    $this->actingAs(courseShowUser(RoleName::ADMIN))
        ->get(route('admin.courses.show', $course))
        ->assertOk()
        ->assertSee(CourseState::QUARTERS_CONFIGURED->value)
        ->assertSee('Q1')
        ->assertSee('Q2')
        ->assertSee('2026-10-01')
        ->assertSee('No decision enablement configured yet.')
        ->assertSee('No co-faculty assigned.')
        ->assertSee('No firms have been created for this course.');
});

it('allows admins to view a deployed course with full configuration and firms', function () {
    $course = courseShowCourse([
        'name' => 'Deployed Detail Course',
        'state' => CourseState::DEPLOYED_TO_FACULTY,
        'industry_config' => [
            'gdp_growth' => 5.5,
            'gdp_drift' => 0.75,
            'demand_profile' => 'stable_growth',
        ],
        'deployed_to_faculty_at' => now(),
    ]);
    addCourseShowQuarter($course, 1);
    addCourseShowQuarter($course, 2);
    addCourseShowDecisionEnablements($course);
    [$primary, $coFaculty] = addCourseShowFaculty($course);
    addCourseShowFirms($course);

    $this->actingAs(courseShowUser(RoleName::ADMIN))
        ->get(route('admin.courses.show', $course))
        ->assertOk()
        ->assertSee('Deployed Detail Course')
        ->assertSee(CourseState::DEPLOYED_TO_FACULTY->value)
        ->assertSee('CF Manufacturing')
        ->assertSee('Q1')
        ->assertSee('2 enabled / 2 categories')
        ->assertSee('stable_growth')
        ->assertSee($primary->name)
        ->assertSee($coFaculty->name)
        ->assertSee('Firm 1')
        ->assertSee('Firm 2')
        ->assertSee('Engine seed')
        ->assertSee('Faculty')
        ->assertSee('Not deployed');
});

it('renders course activity with causer details and null causers safely', function () {
    $course = courseShowCourse();
    $admin = courseShowUser(RoleName::ADMIN, ['name' => 'Audit Admin', 'email' => 'audit.admin@example.com']);

    activity('course_state')
        ->performedOn($course)
        ->causedBy($admin)
        ->log('state transitioned');

    activity('course_state')
        ->performedOn($course)
        ->log('system activity');

    $this->actingAs(courseShowUser(RoleName::ADMIN))
        ->get(route('admin.courses.show', $course))
        ->assertOk()
        ->assertSee('Recent course activity')
        ->assertSee('course_state: state transitioned')
        ->assertSee('Audit Admin')
        ->assertSee('course_state: system activity')
        ->assertSee('System');
});

it('exposes course detail links from the course list without workflow controls', function () {
    $course = courseShowCourse(['name' => 'Linked Detail Course']);

    $this->actingAs(courseShowUser(RoleName::ADMIN));

    Livewire::test(\App\Livewire\Admin\Courses\CourseIndex::class)
        ->assertSee('Linked Detail Course')
        ->assertSee(route('admin.courses.show', $course), false)
        ->assertDontSee('Edit course')
        ->assertDontSee('Deploy reversal')
        ->assertDontSee('Deploy to faculty')
        ->assertDontSee('/edit');
});

it('does not render edit deploy reversal or workflow actions on the detail page', function () {
    $course = courseShowCourse(['state' => CourseState::DEPLOYED_TO_FACULTY]);

    $this->actingAs(courseShowUser(RoleName::ADMIN))
        ->get(route('admin.courses.show', $course))
        ->assertOk()
        ->assertDontSee('Edit course')
        ->assertDontSee('Deploy reversal')
        ->assertDontSee('Deploy to faculty')
        ->assertDontSee('Invite students')
        ->assertDontSee('Run engine');
});
