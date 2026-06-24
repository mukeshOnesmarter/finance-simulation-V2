<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Events\CourseDeployedToFacultyBroadcast;
use App\Livewire\Admin\Courses\Wizard\DeployStep;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\User;
use App\Notifications\CourseDeployedToFaculty;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function wizardDeploymentUser(RoleName $role = RoleName::ADMIN, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

function wizardDeploymentScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function wizardDeploymentCourse(): array
{
    $admin = wizardDeploymentUser(RoleName::ADMIN);
    $primaryFaculty = wizardDeploymentUser(RoleName::FACULTY, [
        'name' => 'Deploy Primary Faculty',
        'email' => 'deploy.primary@example.com',
    ]);
    $coFaculty = wizardDeploymentUser(RoleName::FACULTY, [
        'name' => 'Deploy Co Faculty',
        'email' => 'deploy.co@example.com',
    ]);
    $course = Course::factory()->create([
        'scenario_id' => wizardDeploymentScenario()->id,
        'name' => 'Deployment Side Effects Course',
        'state' => CourseState::FACULTY_ASSIGNED,
        'primary_faculty_user_id' => $primaryFaculty->id,
        'num_firms' => 4,
    ]);

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $primaryFaculty->id,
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

    return [$admin, $course, $primaryFaculty, $coFaculty];
}

it('creates deployment side effects only once at deploy time', function () {
    [$admin, $course, $primaryFaculty, $coFaculty] = wizardDeploymentCourse();

    Notification::fake();
    Event::fake([CourseDeployedToFacultyBroadcast::class]);

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and($course->deployed_to_faculty_at)->toBeNull();

    Notification::assertNothingSent();
    Event::assertNotDispatched(CourseDeployedToFacultyBroadcast::class);

    $this->actingAs($admin);

    Livewire::test(DeployStep::class, ['course' => $course])
        ->call('deploy')
        ->assertRedirect(route('admin.courses.show', $course));

    $course->refresh();
    $firms = Firm::query()->where('course_id', $course->id)->orderBy('firm_number')->get();

    expect($firms)->toHaveCount(4)
        ->and($firms->pluck('firm_number')->all())->toBe([1, 2, 3, 4])
        ->and($firms->pluck('name')->all())->toBe(['Firm 1', 'Firm 2', 'Firm 3', 'Firm 4'])
        ->and($firms->every(fn (Firm $firm): bool => is_int($firm->engine_seed) && $firm->engine_seed > 0))->toBeTrue()
        ->and($course->state)->toBe(CourseState::DEPLOYED_TO_FACULTY)
        ->and($course->deployed_to_faculty_at)->not->toBeNull();

    Notification::assertSentTo($primaryFaculty, CourseDeployedToFaculty::class, 1);
    Notification::assertSentTo($coFaculty, CourseDeployedToFaculty::class, 1);
    Event::assertDispatched(CourseDeployedToFacultyBroadcast::class, 2);

    Notification::fake();
    Event::fake([CourseDeployedToFacultyBroadcast::class]);

    $this->get(route('admin.courses.wizard.deploy', $course->refresh()))
        ->assertRedirect(route('admin.courses.show', $course));

    expect(Firm::query()->where('course_id', $course->id)->count())->toBe(4)
        ->and($course->refresh()->state)->toBe(CourseState::DEPLOYED_TO_FACULTY);

    Notification::assertNothingSent();
    Event::assertNotDispatched(CourseDeployedToFacultyBroadcast::class);
});

