<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Admin\Courses\Wizard\BasicInfoStep;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\Firm;
use App\Models\Institution;
use App\Models\Scenario;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    $this->seed(\Database\Seeders\ProductScenarioSeeder::class);
    $this->seed(\Database\Seeders\CfManufacturingScenarioSeeder::class);
});

function basicInfoStepUser(RoleName $role = RoleName::ADMIN): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function basicInfoScenario(): Scenario
{
    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

it('allows admins to access step one', function () {
    Institution::factory()->create(['name' => 'Active Step One University']);

    $this->actingAs(basicInfoStepUser())
        ->get(route('admin.courses.create'))
        ->assertOk()
        ->assertSee('Course setup')
        ->assertSee('Save and continue')
        ->assertSee('Active Step One University')
        ->assertSee('CF Manufacturing');
});

it('denies faculty and students from step one', function (RoleName $role) {
    $this->actingAs(basicInfoStepUser($role))
        ->get(route('admin.courses.create'))
        ->assertForbidden();
})->with([
    'faculty' => RoleName::FACULTY,
    'student' => RoleName::STUDENT,
]);

it('validates required fields dates and non negative numbers', function () {
    $this->actingAs(basicInfoStepUser());

    Livewire::test(BasicInfoStep::class)
        ->set('name', '')
        ->set('institution_id', '')
        ->set('scenario_id', '')
        ->set('start_date', '2026-09-10')
        ->set('end_date', '2026-09-01')
        ->set('num_quarters', 0)
        ->set('num_firms', 0)
        ->set('days_per_quarter', -1)
        ->set('max_students', -1)
        ->set('license_fee_per_student_usd', -1)
        ->set('total_invoice_usd', -1)
        ->call('save')
        ->assertHasErrors([
            'name' => 'required',
            'institution_id' => 'required',
            'scenario_id' => 'required',
            'end_date' => 'after_or_equal',
            'num_quarters' => 'min',
            'num_firms' => 'min',
            'days_per_quarter' => 'min',
            'max_students' => 'min',
            'license_fee_per_student_usd' => 'min',
            'total_invoice_usd' => 'min',
        ]);
});

it('shows only active institutions and rejects inactive institutions', function () {
    $active = Institution::factory()->create(['name' => 'Visible Active Institution', 'active' => true]);
    $inactive = Institution::factory()->create(['name' => 'Hidden Inactive Institution', 'active' => false]);

    $this->actingAs(basicInfoStepUser());

    Livewire::test(BasicInfoStep::class)
        ->assertSee('Visible Active Institution')
        ->assertDontSee('Hidden Inactive Institution')
        ->set('name', 'Inactive Institution Course')
        ->set('institution_id', $inactive->id)
        ->set('scenario_id', basicInfoScenario()->id)
        ->set('num_quarters', 4)
        ->set('num_firms', 6)
        ->call('save')
        ->assertHasErrors(['institution_id' => 'exists']);

    expect($active->exists)->toBeTrue();
});

it('shows only active scenarios defaults when one active scenario exists and rejects inactive scenarios', function () {
    $institution = Institution::factory()->create();
    $activeScenario = basicInfoScenario();
    $inactiveScenario = Scenario::factory()->create([
        'name' => 'Inactive Scenario Option',
        'active' => false,
    ]);

    $this->actingAs(basicInfoStepUser());

    Livewire::test(BasicInfoStep::class)
        ->assertSet('scenario_id', (string) $activeScenario->id)
        ->assertSee('CF Manufacturing')
        ->assertDontSee('Inactive Scenario Option')
        ->set('name', 'Inactive Scenario Course')
        ->set('institution_id', $institution->id)
        ->set('scenario_id', $inactiveScenario->id)
        ->set('num_quarters', 4)
        ->set('num_firms', 6)
        ->call('save')
        ->assertHasErrors(['scenario_id' => 'exists']);
});

it('creates only a course record and redirects to step two', function () {
    $admin = basicInfoStepUser();
    $institution = Institution::factory()->create();
    $scenario = basicInfoScenario();

    $this->actingAs($admin);

    Livewire::test(BasicInfoStep::class)
        ->set('name', 'Phase Two Finance Course')
        ->set('institution_id', $institution->id)
        ->set('scenario_id', $scenario->id)
        ->set('start_date', '2026-09-01')
        ->set('end_date', '2026-12-15')
        ->set('num_quarters', 4)
        ->set('num_firms', 8)
        ->set('days_per_quarter', 7)
        ->set('max_students', 120)
        ->set('license_fee_per_student_usd', 49.99)
        ->set('total_invoice_usd', 5998.80)
        ->set('payment_mode', 'invoice')
        ->set('payment_status', 'pending')
        ->set('ai_analysis_enabled', true)
        ->call('save');

    $course = Course::query()->where('name', 'Phase Two Finance Course')->firstOrFail();

    expect($course->state)->toBe(CourseState::CREATED)
        ->and($course->session_code)->toMatch('/^\d{8}$/')
        ->and($course->join_code)->toHaveLength(12)
        ->and($course->created_by_admin_user_id)->toBe($admin->id)
        ->and($course->institution_id)->toBe($institution->id)
        ->and($course->scenario_id)->toBe($scenario->id)
        ->and($course->num_quarters)->toBe(4)
        ->and($course->num_firms)->toBe(8)
        ->and($course->ai_analysis_enabled)->toBeTrue()
        ->and(CourseQuarter::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(CourseFaculty::query()->where('course_id', $course->id)->count())->toBe(0);

    expect(session('errors'))->toBeNull();

    Livewire::test(BasicInfoStep::class)
        ->set('name', 'Redirect Check Course')
        ->set('institution_id', $institution->id)
        ->set('scenario_id', $scenario->id)
        ->set('num_quarters', 2)
        ->set('num_firms', 3)
        ->call('save')
        ->assertRedirect(route('admin.courses.wizard.quarters', Course::query()->where('name', 'Redirect Check Course')->firstOrFail()));
});
