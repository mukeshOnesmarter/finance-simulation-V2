<?php

use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Notifications\NotificationInbox;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Firm;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use App\Notifications\CourseDeployedToFaculty;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase3FoundationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase3FoundationScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase3FoundationCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => phase3FoundationScenario()->id,
        'name' => 'Phase 3 Foundation Course',
        'state' => CourseState::DEPLOYED_TO_FACULTY,
        'num_quarters' => 2,
        'num_firms' => 2,
        'industry_config' => [
            'gdp_growth' => 5.0,
            'gdp_drift' => 0.5,
            'demand_profile' => 'stable_growth',
        ],
        'session_code' => '31415926',
        'join_code' => 'PhaseThree01',
        'deployed_to_faculty_at' => now(),
    ], $attributes));
}

function phase3FoundationAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function phase3FoundationConfigureCourse(Course $course): void
{
    foreach ([1, 2] as $quarterNumber) {
        CourseQuarter::factory()->for($course)->create([
            'quarter_number' => $quarterNumber,
            'start_date' => now()->addDays(($quarterNumber - 1) * 10)->toDateString(),
            'end_date' => now()->addDays(($quarterNumber * 10) - 1)->toDateString(),
            'decision_deadline_at' => now()->addDays(($quarterNumber * 10) - 3),
            'certification_deadline_at' => now()->addDays(($quarterNumber * 10) - 2),
        ]);
    }

    ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->orderBy('sort_order')
        ->take(3)
        ->get()
        ->each(function (ScenarioDecisionCategory $category) use ($course): void {
            foreach ([1, 2] as $quarterNumber) {
                CourseQuarterDecisionEnabled::query()->create([
                    'course_id' => $course->id,
                    'quarter_number' => $quarterNumber,
                    'scenario_decision_category_id' => $category->id,
                    'enabled' => true,
                    'read_only' => false,
                ]);
            }
        });

    foreach ([1, 2] as $firmNumber) {
        Firm::factory()->for($course)->create([
            'firm_number' => $firmNumber,
            'name' => "Firm {$firmNumber}",
        ]);
    }
}

function phase3FoundationNotification(User $faculty, Course $course, string $message = 'Your FLEXEE course has been deployed.'): string
{
    $id = (string) Str::uuid();

    DB::table('notifications')->insert([
        'id' => $id,
        'type' => CourseDeployedToFaculty::class,
        'notifiable_type' => User::class,
        'notifiable_id' => $faculty->id,
        'data' => json_encode([
            'course_id' => $course->id,
            'course_name' => $course->name,
            'institution' => $course->institution?->name,
            'scenario' => $course->scenario?->name,
            'session_code' => $course->session_code,
            'join_code' => $course->join_code,
            'message' => $message,
            'target_url' => route('faculty.courses.index'),
        ]),
        'read_at' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

it('proves the faculty foundation flow works end to end without later workflow side effects', function () {
    $faculty = phase3FoundationUser(RoleName::FACULTY);
    $coFaculty = phase3FoundationUser(RoleName::FACULTY);
    $course = phase3FoundationCourse();
    phase3FoundationAssignFaculty($course, $faculty, 'primary');
    phase3FoundationAssignFaculty($course, $coFaculty, 'co');
    phase3FoundationConfigureCourse($course);
    $notificationId = phase3FoundationNotification($faculty, $course, 'Foundation course deployed');

    $this->actingAs($faculty)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Assigned courses')
        ->assertSee('1')
        ->assertSee('Phase 3 Foundation Course')
        ->assertSee('Begin Invitations');

    $this->actingAs($faculty)
        ->get(route('faculty.courses.index'))
        ->assertOk()
        ->assertSee('Phase 3 Foundation Course')
        ->assertSee('primary')
        ->assertSee('Begin Invitations');

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $course))
        ->assertOk()
        ->assertSee('Phase 3 Foundation Course')
        ->assertSee($course->institution->name)
        ->assertSee('CF Manufacturing')
        ->assertSee('Q1')
        ->assertSee('3 enabled / 3 categories')
        ->assertSee('stable_growth')
        ->assertSee('Firm 1')
        ->assertSee('Firm 2')
        ->assertSee('Enrollment management arrives in Phase 3 Batch 2.')
        ->assertSee('Student progress arrives after student workflows exist.');

    $this->actingAs($faculty)
        ->get(route('faculty.notifications.index'))
        ->assertOk()
        ->assertSee('Foundation course deployed')
        ->assertSee('Phase 3 Foundation Course');

    Livewire::actingAs($faculty)
        ->test(NotificationInbox::class)
        ->call('markAsRead', $notificationId)
        ->assertSee('Read');

    expect($faculty->fresh()->unreadNotifications()->count())->toBe(0)
        ->and(Invitation::query()->where('course_id', $course->id)->count())->toBe(0)
        ->and(Firm::query()->where('course_id', $course->id)->count())->toBe(2)
        ->and(DB::table('engine_results')->count())->toBe(0)
        ->and(DB::getSchemaBuilder()->hasTable('certifications'))->toBeFalse();
});
