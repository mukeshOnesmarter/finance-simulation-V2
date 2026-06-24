<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CourseIndex;
use App\Models\Course;
use App\Models\Firm;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function facultyCourseIndexUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function facultyCourseIndexCourseFor(User $faculty, string $role = 'primary', array $attributes = []): Course
{
    $course = Course::factory()->create($attributes);
    $course->faculty()->attach($faculty->id, [
        'role' => $role,
        'added_at' => now(),
    ]);

    return $course->refresh();
}

it('allows faculty and multi-role faculty users to access the course list', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);
    $multiRole = facultyCourseIndexUser(RoleName::ADMIN, RoleName::FACULTY);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.index'))
        ->assertOk()
        ->assertSee('My Courses');

    $this->actingAs($multiRole)
        ->get(route('faculty.courses.index'))
        ->assertOk()
        ->assertSee('My Courses');
});

it('denies students and admin-only users', function (RoleName $role) {
    $this->actingAs(facultyCourseIndexUser($role))
        ->get(route('faculty.courses.index'))
        ->assertForbidden();
})->with([
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('shows only courses assigned to the current faculty user', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);
    $otherFaculty = facultyCourseIndexUser(RoleName::FACULTY);

    facultyCourseIndexCourseFor($faculty, 'primary', ['name' => 'Assigned Course']);
    facultyCourseIndexCourseFor($otherFaculty, 'primary', ['name' => 'Other Faculty Course']);
    Course::factory()->create(['name' => 'Unassigned Course']);

    Livewire::actingAs($faculty)
        ->test(CourseIndex::class)
        ->assertSee('Assigned Course')
        ->assertDontSee('Other Faculty Course')
        ->assertDontSee('Unassigned Course');
});

it('does not show courses merely because the user is also admin', function () {
    $user = facultyCourseIndexUser(RoleName::ADMIN, RoleName::FACULTY);

    facultyCourseIndexCourseFor($user, 'primary', ['name' => 'Assigned Multi Role Course']);
    Course::factory()->create(['name' => 'Admin Visible Elsewhere']);

    Livewire::actingAs($user)
        ->test(CourseIndex::class)
        ->assertSee('Assigned Multi Role Course')
        ->assertDontSee('Admin Visible Elsewhere');
});

it('displays primary and co faculty role badges', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);

    facultyCourseIndexCourseFor($faculty, 'primary', ['name' => 'Primary Role Course']);
    facultyCourseIndexCourseFor($faculty, 'co', ['name' => 'Co Role Course']);

    Livewire::actingAs($faculty)
        ->test(CourseIndex::class)
        ->assertSee('Primary Role Course')
        ->assertSee('primary')
        ->assertSee('Co Role Course')
        ->assertSee('co');
});

it('filters by faculty role', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);

    facultyCourseIndexCourseFor($faculty, 'primary', ['name' => 'Primary Filter Course']);
    facultyCourseIndexCourseFor($faculty, 'co', ['name' => 'Co Filter Course']);

    Livewire::actingAs($faculty)
        ->test(CourseIndex::class)
        ->set('roleFilter', 'primary')
        ->assertSee('Primary Filter Course')
        ->assertDontSee('Co Filter Course')
        ->set('roleFilter', 'co')
        ->assertSee('Co Filter Course')
        ->assertDontSee('Primary Filter Course')
        ->set('roleFilter', 'all')
        ->assertSee('Primary Filter Course')
        ->assertSee('Co Filter Course');
});

it('filters by course state', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);

    facultyCourseIndexCourseFor($faculty, 'primary', ['name' => 'Active State Course', 'state' => CourseState::ACTIVE]);
    facultyCourseIndexCourseFor($faculty, 'primary', ['name' => 'Completed State Course', 'state' => CourseState::COMPLETED]);

    Livewire::actingAs($faculty)
        ->test(CourseIndex::class)
        ->set('stateFilter', CourseState::ACTIVE->value)
        ->assertSee('Active State Course')
        ->assertDontSee('Completed State Course');
});

it('searches by course institution and scenario names', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);
    $institution = Institution::factory()->create(['name' => 'Needle University']);
    $scenario = Scenario::factory()->create(['name' => 'Needle Scenario']);

    facultyCourseIndexCourseFor($faculty, 'primary', ['name' => 'Course Needle', 'institution_id' => Institution::factory(), 'scenario_id' => Scenario::factory()]);
    facultyCourseIndexCourseFor($faculty, 'primary', ['name' => 'Institution Match', 'institution_id' => $institution->id, 'scenario_id' => Scenario::factory()]);
    facultyCourseIndexCourseFor($faculty, 'primary', ['name' => 'Scenario Match', 'institution_id' => Institution::factory(), 'scenario_id' => $scenario->id]);
    facultyCourseIndexCourseFor($faculty, 'primary', ['name' => 'Hidden Course', 'institution_id' => Institution::factory(), 'scenario_id' => Scenario::factory()]);

    Livewire::actingAs($faculty)
        ->test(CourseIndex::class)
        ->set('search', 'Course Needle')
        ->assertSee('Course Needle')
        ->assertDontSee('Hidden Course')
        ->set('search', 'Needle University')
        ->assertSee('Institution Match')
        ->assertDontSee('Hidden Course')
        ->set('search', 'Needle Scenario')
        ->assertSee('Scenario Match')
        ->assertDontSee('Hidden Course');
});

it('hydrates URL query parameters into filters', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.index', [
            'stateFilter' => CourseState::ACTIVE->value,
            'roleFilter' => 'co',
            'search' => 'needle',
        ]))
        ->assertOk()
        ->assertSee('&quot;stateFilter&quot;:&quot;ACTIVE&quot;', false)
        ->assertSee('&quot;roleFilter&quot;:&quot;co&quot;', false)
        ->assertSee('&quot;search&quot;:&quot;needle&quot;', false);
});

it('sorts by default deployed date descending then created date descending', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);

    facultyCourseIndexCourseFor($faculty, 'primary', [
        'name' => 'Old Deployed Course',
        'deployed_to_faculty_at' => now()->subDays(4),
        'created_at' => now()->subDay(),
    ]);
    facultyCourseIndexCourseFor($faculty, 'primary', [
        'name' => 'New Deployed Older Created Course',
        'deployed_to_faculty_at' => now(),
        'created_at' => now()->subDays(2),
    ]);
    facultyCourseIndexCourseFor($faculty, 'primary', [
        'name' => 'New Deployed Newer Created Course',
        'deployed_to_faculty_at' => now(),
        'created_at' => now(),
    ]);

    Livewire::actingAs($faculty)
        ->test(CourseIndex::class)
        ->assertSeeInOrder([
            'New Deployed Newer Created Course',
            'New Deployed Older Created Course',
            'Old Deployed Course',
        ]);
});

it('sorts by name institution scenario and state', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);

    $alphaInstitution = Institution::factory()->create(['name' => 'Alpha Institution']);
    $zetaInstitution = Institution::factory()->create(['name' => 'Zeta Institution']);
    $alphaScenario = Scenario::factory()->create(['name' => 'Alpha Scenario']);
    $zetaScenario = Scenario::factory()->create(['name' => 'Zeta Scenario']);

    facultyCourseIndexCourseFor($faculty, 'primary', [
        'name' => 'Zeta Course',
        'institution_id' => $zetaInstitution->id,
        'scenario_id' => $zetaScenario->id,
        'state' => CourseState::COMPLETED,
    ]);
    facultyCourseIndexCourseFor($faculty, 'primary', [
        'name' => 'Alpha Course',
        'institution_id' => $alphaInstitution->id,
        'scenario_id' => $alphaScenario->id,
        'state' => CourseState::ACTIVE,
    ]);

    Livewire::actingAs($faculty)
        ->test(CourseIndex::class)
        ->call('sortBy', 'name')
        ->assertSeeInOrder(['Alpha Course', 'Zeta Course'])
        ->call('sortBy', 'institution')
        ->assertSeeInOrder(['Alpha Institution', 'Zeta Institution'])
        ->call('sortBy', 'scenario')
        ->assertSeeInOrder(['Alpha Scenario', 'Zeta Scenario'])
        ->call('sortBy', 'state')
        ->assertSeeInOrder([CourseState::ACTIVE->value, CourseState::COMPLETED->value]);
});

it('shows next action labels from the resolver', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);

    facultyCourseIndexCourseFor($faculty, 'primary', [
        'name' => 'Invitation Action Course',
        'state' => CourseState::DEPLOYED_TO_FACULTY,
    ]);
    facultyCourseIndexCourseFor($faculty, 'primary', [
        'name' => 'Setup Waiting Course',
        'state' => CourseState::FACULTY_ASSIGNED,
    ]);

    Livewire::actingAs($faculty)
        ->test(CourseIndex::class)
        ->assertSee('Begin Invitations')
        ->assertSee('Awaiting Admin Setup')
        ->assertDontSee('faculty.invitations');
});

it('paginates at twenty five courses per page', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);

    for ($i = 1; $i <= 26; $i++) {
        facultyCourseIndexCourseFor($faculty, 'primary', [
            'name' => sprintf('Paged Course %02d', $i),
            'deployed_to_faculty_at' => now()->subDays($i),
        ]);
    }

    Livewire::actingAs($faculty)
        ->test(CourseIndex::class)
        ->assertSee('Paged Course 01')
        ->assertSee('Paged Course 25')
        ->assertDontSee('Paged Course 26');
});

it('creates no invitation firm deploy student or engine side effects', function () {
    $faculty = facultyCourseIndexUser(RoleName::FACULTY);
    facultyCourseIndexCourseFor($faculty, 'primary', ['name' => 'Safe List Course']);

    Livewire::actingAs($faculty)
        ->test(CourseIndex::class)
        ->assertOk();

    expect(Firm::query()->count())->toBe(0)
        ->and(Invitation::query()->count())->toBe(0)
        ->and(DB::table('engine_results')->count())->toBe(0);
});

