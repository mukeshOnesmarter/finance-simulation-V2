<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Admin\Courses\CourseIndex;
use App\Models\Course;
use App\Models\Institution;
use App\Models\Scenario;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    $this->seed(\Database\Seeders\ProductScenarioSeeder::class);
    $this->seed(\Database\Seeders\CfManufacturingScenarioSeeder::class);
});

function courseIndexViewUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function seededManufacturingScenario(): Scenario
{
    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

it('loads the course list for admins', function () {
    $this->actingAs(courseIndexViewUser(RoleName::ADMIN))
        ->get(route('admin.courses.index'))
        ->assertOk()
        ->assertSee('Courses');
});

it('shows an empty course list state', function () {
    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->assertSee('No courses found.');
});

it('shows course rows with institution scenario state counts primary faculty and created date', function () {
    $institution = Institution::factory()->create(['name' => 'Acme University']);
    $faculty = User::factory()->create(['name' => 'Professor Finance']);
    $course = Course::factory()
        ->forInstitution($institution)
        ->forScenario(seededManufacturingScenario())
        ->withPrimaryFaculty($faculty)
        ->create([
            'name' => 'Corporate Finance Spring',
            'state' => CourseState::ACTIVE,
            'num_quarters' => 5,
            'num_firms' => 8,
            'created_at' => now()->subDays(2),
        ]);

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->assertSee($course->name)
        ->assertSee('Acme University')
        ->assertSee('CF Manufacturing')
        ->assertSee(CourseState::ACTIVE->value)
        ->assertSee('5')
        ->assertSee('8')
        ->assertSee('Professor Finance')
        ->assertSee($course->created_at->format('Y-m-d'));
});

it('sorts by created date descending by default', function () {
    Course::factory()->forScenario(seededManufacturingScenario())->create([
        'name' => 'Older Course',
        'created_at' => now()->subDays(5),
    ]);
    Course::factory()->forScenario(seededManufacturingScenario())->create([
        'name' => 'Newer Course',
        'created_at' => now()->subDay(),
    ]);

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->assertSeeInOrder(['Newer Course', 'Older Course']);
});

it('sorts by course name', function () {
    Course::factory()->forScenario(seededManufacturingScenario())->create(['name' => 'Zulu Course']);
    Course::factory()->forScenario(seededManufacturingScenario())->create(['name' => 'Alpha Course']);

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->call('sortBy', 'name')
        ->assertSeeInOrder(['Alpha Course', 'Zulu Course']);
});

it('sorts by institution name', function () {
    $alpha = Institution::factory()->create(['name' => 'Alpha Institution']);
    $zulu = Institution::factory()->create(['name' => 'Zulu Institution']);

    Course::factory()->forInstitution($zulu)->forScenario(seededManufacturingScenario())->create(['name' => 'Zulu Institution Course']);
    Course::factory()->forInstitution($alpha)->forScenario(seededManufacturingScenario())->create(['name' => 'Alpha Institution Course']);

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->call('sortBy', 'institution')
        ->assertSeeInOrder(['Alpha Institution Course', 'Zulu Institution Course']);
});

it('sorts by scenario name', function () {
    $alphaScenario = Scenario::factory()->create(['name' => 'Alpha Scenario', 'code' => 'ALPHA_SCENARIO']);
    $zuluScenario = Scenario::factory()->create(['name' => 'Zulu Scenario', 'code' => 'ZULU_SCENARIO']);

    Course::factory()->forScenario($zuluScenario)->create(['name' => 'Zulu Scenario Course']);
    Course::factory()->forScenario($alphaScenario)->create(['name' => 'Alpha Scenario Course']);

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->call('sortBy', 'scenario')
        ->assertSeeInOrder(['Alpha Scenario Course', 'Zulu Scenario Course']);
});

it('sorts by state', function () {
    Course::factory()->forScenario(seededManufacturingScenario())->create([
        'name' => 'Created State Course',
        'state' => CourseState::CREATED,
    ]);
    Course::factory()->forScenario(seededManufacturingScenario())->create([
        'name' => 'Active State Course',
        'state' => CourseState::ACTIVE,
    ]);

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->call('sortBy', 'state')
        ->assertSeeInOrder(['Active State Course', 'Created State Course']);
});

it('filters by state using course state enum values', function () {
    Course::factory()->forScenario(seededManufacturingScenario())->create([
        'name' => 'Active Filter Course',
        'state' => CourseState::ACTIVE,
    ]);
    Course::factory()->forScenario(seededManufacturingScenario())->create([
        'name' => 'Created Filter Course',
        'state' => CourseState::CREATED,
    ]);

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->set('stateFilter', CourseState::ACTIVE->value)
        ->assertSee('Active Filter Course')
        ->assertDontSee('Created Filter Course');
});

it('uses only active institutions in the institution filter options', function () {
    Institution::factory()->create(['name' => 'Active Filter Institution', 'active' => true]);
    Institution::factory()->create(['name' => 'Inactive Filter Institution', 'active' => false]);

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->assertSee('Active Filter Institution')
        ->assertDontSee('Inactive Filter Institution');
});

it('filters courses by institution', function () {
    $alpha = Institution::factory()->create(['name' => 'Alpha Course Institution']);
    $beta = Institution::factory()->create(['name' => 'Beta Course Institution']);

    Course::factory()->forInstitution($alpha)->forScenario(seededManufacturingScenario())->create(['name' => 'Alpha Institution Course']);
    Course::factory()->forInstitution($beta)->forScenario(seededManufacturingScenario())->create(['name' => 'Beta Institution Course']);

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->set('institutionFilter', $alpha->id)
        ->assertSee('Alpha Institution Course')
        ->assertDontSee('Beta Institution Course');
});

it('paginates courses at twenty five per page', function () {
    Course::factory()->count(26)->forScenario(seededManufacturingScenario())->create();

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->assertViewHas('courses', fn ($courses) => $courses->total() === 26 && $courses->perPage() === 25);
});

it('does not expose course detail create edit or deploy controls', function () {
    Course::factory()->forScenario(seededManufacturingScenario())->create(['name' => 'Read Only Course']);

    $this->actingAs(courseIndexViewUser(RoleName::ADMIN));

    Livewire::test(CourseIndex::class)
        ->assertSee('Read Only Course')
        ->assertDontSee('Create course')
        ->assertDontSee('Edit course')
        ->assertDontSee('Deploy to faculty')
        ->assertDontSee('View course')
        ->assertDontSee('/admin/courses/create')
        ->assertDontSee('/edit');
});
