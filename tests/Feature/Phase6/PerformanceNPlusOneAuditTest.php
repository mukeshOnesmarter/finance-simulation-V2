<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificateManagement;
use App\Livewire\Faculty\Courses\QuarterAnalyticsOverview;
use App\Livewire\Faculty\Courses\QuarterDecisionImpactReview;
use App\Livewire\Faculty\Courses\QuarterFirmRanking;
use App\Livewire\Student\Dashboard;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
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

function phase6PerfUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase6PerfScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase6PerfCourse(): Course
{
    return Course::factory()->create([
        'scenario_id' => phase6PerfScenario()->id,
        'name' => 'Phase 6 Performance Audit Course',
        'state' => CourseState::ACTIVE,
    ]);
}

function phase6PerfAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function phase6PerfResults(array $overrides = []): array
{
    return array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), [
        'is_p1_rev' => 1000.0,
        'is_p2_rev' => 500.0,
        'is_returns' => 20.0,
        'is_rebates' => 10.0,
        'is_raw_mat' => 200.0,
        'is_labor' => 120.0,
        'is_overhead' => 80.0,
        'is_end_inv' => 40.0,
        'is_lifo_adj' => 5.0,
        'is_carry' => 6.0,
        'is_marketing' => 75.0,
        'is_freight' => 120.0,
        'is_sl_penalties' => 5.0,
        'is_excise' => 8.0,
        'is_inspection' => 35.0,
        'is_admin' => 50.0,
        'is_warranty' => 18.0,
        'is_interest' => 15.0,
        'is_other' => 5.0,
        'is_tax' => 60.0,
        'bs_cash' => 1500.0,
        'bs_inventory' => 250.0,
        'n5_balance' => 600.0,
        'n5_cov_curr' => 2.2,
        'n5_cov_de' => 0.4,
        'n3_lifo_chg' => 10.0,
        'cf_net_income' => 700.0,
        'cf_depr' => 40.0,
        'cf_rou' => 0.0,
        'cf_lifo' => 5.0,
        'cf_ar_chg' => 10.0,
        'cf_inv_chg' => 20.0,
        'cf_prepaid_chg' => 3.0,
        'cf_ap_chg' => 12.0,
        'cf_accrued_chg' => 4.0,
        'cf_warranty_chg' => 2.0,
        'cf_def_rev_chg' => 0.0,
        'cf_excise_chg' => 1.0,
    ], $overrides);
}

function phase6PerfDecision(CourseQuarter $quarter, Firm $firm, string $category, array $decisions): void
{
    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => $category,
            'decisions' => $decisions,
            'submitted_at' => now(),
            'locked_at' => now(),
        ]);
}

function phase6PerfAddDecisions(CourseQuarter $quarter, Firm $firm): void
{
    foreach ([
        'pricing' => ['price_p1_r1' => 500, 'price_p2_r1' => 700],
        'production' => ['p1_production' => 1000, 'p2_production' => 600, 'postponed_flag' => 'YES'],
        'sourcing' => ['primary_supplier' => 'SUP005', 'primary_alloc' => 0.8],
        'quality' => ['inspection_level' => 'FULL'],
        'logistics' => ['logistics_mode' => 'AIR'],
        'marketing' => ['marketing_budget_pct' => 0.08],
        'notes_elections' => ['inv_method' => 'LIFO', 'warranty_rate' => 0.02],
    ] as $category => $decisions) {
        phase6PerfDecision($quarter, $firm, $category, $decisions);
    }
}

function phase6PerfFixture(int $firmCount = 20, int $studentCount = 40): array
{
    $faculty = phase6PerfUser(RoleName::FACULTY);
    $student = phase6PerfUser(RoleName::STUDENT);
    $course = phase6PerfCourse();
    $quarter = CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(3),
        'closed_at' => now()->subDay(),
    ]);

    phase6PerfAssignFaculty($course, $faculty);

    $firms = collect();
    $enrollments = collect();

    for ($i = 1; $i <= $firmCount; $i++) {
        $firm = Firm::factory()->for($course)->create([
            'firm_number' => $i,
            'name' => "Performance Firm {$i}",
        ]);
        $firms->push($firm);

        if ($i <= $firmCount - 2) {
            EngineResult::factory()
                ->forCourseQuarter($quarter)
                ->forFirm($firm)
                ->create([
                    'results' => phase6PerfResults([
                        'is_p1_rev' => 1000.0 + ($i * 100),
                        'bs_cash' => 1500.0 + ($i * 25),
                        'n5_balance' => 600.0 + ($i * 10),
                    ]),
                    'generated_at' => now()->subDay(),
                ]);
        } elseif ($i === $firmCount - 1) {
            EngineResult::factory()
                ->forCourseQuarter($quarter)
                ->forFirm($firm)
                ->create([
                    'results' => ['is_p1_rev' => 100.0],
                    'generated_at' => now()->subDay(),
                ]);
        }

        if ($i !== $firmCount) {
            phase6PerfAddDecisions($quarter, $firm);
        }
    }

    for ($i = 1; $i <= $studentCount; $i++) {
        $assignedFirm = $firms[(int) floor(($i - 1) / 2)] ?? $firms->last();
        $studentUser = $i === 1 ? $student : phase6PerfUser(RoleName::STUDENT);
        $enrollment = Enrollment::factory()->forCourse($course)->create([
            'user_id' => $studentUser->id,
            'state' => EnrollmentState::ASSIGNED,
            'assigned_to_firm_id' => $assignedFirm->id,
            'assigned_at' => now(),
            'registered_at' => now(),
        ]);

        FirmTeamMember::factory()->for($assignedFirm)->for($studentUser)->create([
            'active' => true,
            'removed_at' => null,
        ]);

        $enrollments->push($enrollment);

        Certificate::factory()
            ->forEnrollment($enrollment)
            ->forCourse($course)
            ->forFirm($assignedFirm)
            ->forCourseQuarter($quarter)
            ->issuedBy($faculty)
            ->create([
                'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
                'issued_at' => now()->subDay(),
                'metadata' => [
                    'source' => 'performance_audit',
                    'course_name' => $course->name,
                    'firm_name' => $assignedFirm->name,
                    'quarter_number' => 1,
                ],
            ]);
    }

    return compact('faculty', 'student', 'course', 'quarter', 'firms', 'enrollments');
}

function phase6PerfQueryCount(callable $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $callback();

    $count = count(DB::getQueryLog());

    DB::disableQueryLog();
    DB::flushQueryLog();

    return $count;
}

it('keeps faculty analytics pages within broad query thresholds for a larger course', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = phase6PerfFixture();

    $overviewQueries = phase6PerfQueryCount(fn () => Livewire::actingAs($faculty)
        ->test(QuarterAnalyticsOverview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Performance Firm 1'));

    $rankingQueries = phase6PerfQueryCount(fn () => Livewire::actingAs($faculty)
        ->test(QuarterFirmRanking::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Performance Firm 1'));

    $impactQueries = phase6PerfQueryCount(fn () => Livewire::actingAs($faculty)
        ->test(QuarterDecisionImpactReview::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Performance Firm 1'));

    expect($overviewQueries)->toBeLessThan(90)
        ->and($rankingQueries)->toBeLessThan(90)
        ->and($impactQueries)->toBeLessThan(120);
});

it('keeps certificate management within a broad query threshold for many certificates', function () {
    ['faculty' => $faculty, 'course' => $course] = phase6PerfFixture();

    $queries = phase6PerfQueryCount(fn () => Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Performance Firm 1'));

    expect($queries)->toBeLessThan(130);
});

it('keeps the student dashboard within a broad query threshold for a larger course', function () {
    ['student' => $student] = phase6PerfFixture();

    $queries = phase6PerfQueryCount(fn () => Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertOk());

    expect($queries)->toBeLessThan(80);
});
