<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Cfx\CrossTeamStatementViewer;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxTransitionService;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxDrilldownStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxDrilldownScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxDrilldownCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxDrilldownScenario())->create([
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxDrilldownFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxDrilldownEnroll(User $student, Course $course, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
}

function cfxDrilldownQuarter(Course $course, int $quarterNumber): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'closed_at' => now(),
    ]);
}

function cfxDrilldownResult(CourseQuarter $quarter, Firm $firm, array $overrides = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_merge(cfxDrilldownResultPayload(), $overrides),
        ]);
}

function cfxDrilldownComponent(User $student): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($student)->test(CrossTeamStatementViewer::class);
}

function cfxDrilldownResultPayload(): array
{
    return [
        'is_p1_rev' => 1000.0,
        'is_p2_rev' => 250.0,
        'is_returns' => 50.0,
        'is_rebates' => 25.0,
        'is_raw_mat' => 300.0,
        'is_labor' => 200.0,
        'is_overhead' => 100.0,
        'is_end_inv' => 120.0,
        'is_lifo_adj' => 30.0,
        'is_carry' => 20.0,
        'is_marketing' => 40.0,
        'is_freight' => 30.0,
        'is_sl_penalties' => 10.0,
        'is_excise' => 5.0,
        'is_inspection' => 15.0,
        'is_admin' => 70.0,
        'is_warranty' => 35.0,
        'is_interest' => 22.0,
        'is_other' => 8.0,
        'is_tax' => 80.0,
        'cf_net_income' => 333.0,
        'bs_cash' => 900.0,
        'bs_ar' => 80.0,
        'bs_inventory' => 120.0,
        'bs_prepaid' => 40.0,
        'bs_ppe_gross' => 500.0,
        'bs_accum_depr' => 100.0,
        'bs_rou' => 60.0,
        'bs_tech_net' => 90.0,
        'bs_ap' => 50.0,
        'bs_wages' => 20.0,
        'bs_mkt' => 10.0,
        'bs_warranty_res' => 35.0,
        'bs_sl_accrual' => 5.0,
        'bs_excise' => 8.0,
        'bs_curr_ltd' => 25.0,
        'bs_def_rev' => 15.0,
        'bs_ltd' => 300.0,
        'bs_lease' => 60.0,
        'bs_dtl' => 12.0,
        'bs_common' => 700.0,
        'bs_retained' => 117.0,
        'bs_curr_ni' => 333.0,
        'cf_depr' => 40.0,
        'cf_rou' => 10.0,
        'cf_lifo' => 5.0,
        'cf_ar_chg' => 20.0,
        'cf_inv_chg' => 30.0,
        'cf_prepaid_chg' => 4.0,
        'cf_ap_chg' => 15.0,
        'cf_accrued_chg' => 6.0,
        'cf_warranty_chg' => 7.0,
        'cf_def_rev_chg' => 2.0,
        'cf_excise_chg' => 3.0,
        'cf_capex_mfg' => 100.0,
        'cf_capex_tech' => 50.0,
        'cf_capex_dc' => 25.0,
        'cf_disposal' => 10.0,
        'cf_borrow_proc' => 200.0,
        'cf_borrow_repay' => 60.0,
        'cf_lease_pmt' => 15.0,
        'cf_equity' => 0.0,
        'cf_beg_cash' => 573.0,
        'n2_r1_p1' => 100.0,
        'n2_r1_p2' => 110.0,
        'n2_r2_p1' => 120.0,
        'n2_r2_p2' => 130.0,
        'n2_r3_p1' => 140.0,
        'n2_r3_p2' => 150.0,
        'n2_rebate_open' => 10.0,
        'n2_rebate_added' => 45.0,
        'n2_rebate_paid' => 20.0,
        'n3_raw_mat' => 40.0,
        'n3_wip' => 50.0,
        'n3_fg' => 60.0,
        'n3_in_transit' => 70.0,
        'n3_lifo_res' => 8.0,
        'n3_lifo_chg' => 3.0,
        'n3_overhead' => 90.0,
        'n4_mfg_gross' => 200.0,
        'n4_mfg_depr' => 25.0,
        'n4_mfg_net' => 175.0,
        'n4_tech_gross' => 100.0,
        'n4_tech_depr' => 10.0,
        'n4_tech_net' => 90.0,
        'n4_dc_gross' => 75.0,
        'n4_dc_depr' => 5.0,
        'n4_dc_net' => 70.0,
        'n4_cwip' => 12.0,
        'n4_disposal_nbv' => 4.0,
        'n4_disposal_proc' => 6.0,
        'n4_disposal_gain' => 2.0,
        'n4_util_rate' => 0.87,
        'n5_balance' => 300.0,
        'n5_rate' => 0.08,
        'n5_limit' => 500.0,
        'n5_auto_draw' => 1.0,
        'n5_draw_rate' => 0.04,
        'n5_mat_y1' => 25.0,
        'n5_mat_y2' => 35.0,
        'n5_mat_beyond' => 240.0,
        'n5_cov_curr' => 2.5,
        'n5_cov_de' => 0.4,
        'n5_cov_margin' => 0.22,
        'n5_cov_interest' => 4.2,
        'n5_cov_cash' => 900.0,
        'n5_int_recon' => 18.0,
        'n6_supplier' => 44.0,
        'n6_po_fob' => 1.0,
        'n6_lease' => 66.0,
        'n6_war_open' => 9.0,
        'n6_war_exp' => 35.0,
        'n6_war_paid' => 17.0,
        'n6_sl_open' => 8.0,
        'n6_sl_exp' => 10.0,
        'n6_sl_paid' => 4.0,
        'n6_exc_open' => 7.0,
        'n6_exc_acc' => 5.0,
        'n6_exc_paid' => 3.0,
        'notes_elections' => [
            'inv_method' => 'LIFO',
            'depr_method' => 'Straight Line',
            'sl_class' => 'Operating Expense',
            'proc_terms' => 'FOB Shipping Point',
            'warranty_rate' => 0.02,
        ],
        'raw_secret_token' => 'RAW-SECRET-DRILLDOWN',
    ];
}

function cfxDrilldownSetup(bool $disclosed = true, bool $withResult = true): array
{
    $student = cfxDrilldownStudent();
    $course = cfxDrilldownCourse();
    $viewerFirm = cfxDrilldownFirm($course, 1, 'Viewer Firm');
    $rivalFirm = cfxDrilldownFirm($course, 2, 'Rival Alpha');
    $otherCourse = cfxDrilldownCourse();
    cfxDrilldownFirm($otherCourse, 3, 'Other Course Rival');
    cfxDrilldownEnroll($student, $course, $viewerFirm);
    $quarterOne = cfxDrilldownQuarter($course, 1);
    $quarterSeven = cfxDrilldownQuarter($course, 7);

    if ($withResult) {
        cfxDrilldownResult($quarterOne, $rivalFirm);
        cfxDrilldownResult($quarterSeven, $rivalFirm, [
            'is_p1_rev' => 7777.0,
        ]);
        cfxDrilldownResult($quarterOne, $viewerFirm, [
            'is_p1_rev' => 8888.0,
        ]);
    }

    if ($disclosed) {
        app(CfxTransitionService::class)->triggerBuildDisclosure($course);
    }

    return [$student, $course, $viewerFirm, $rivalFirm, $quarterOne, $quarterSeven];
}

it('does not show drilldown sections before disclosure', function () {
    [$student] = cfxDrilldownSetup(disclosed: false);

    cfxDrilldownComponent($student)
        ->assertSee('Rival statements are locked until the Build Phase disclosure event.')
        ->assertDontSee('Income Statement Summary')
        ->assertDontSee('Balance Sheet Summary')
        ->assertDontSee('Cash Flow Summary')
        ->assertDontSee('Notes Summary');
});

it('shows rival and disclosed build quarter selectors after disclosure', function () {
    [$student] = cfxDrilldownSetup();

    cfxDrilldownComponent($student)
        ->assertSee('Select rival')
        ->assertSee('Rival Alpha')
        ->assertSee('Select quarter')
        ->assertSee('Quarter 1')
        ->assertDontSee('Quarter 7');
});

it('shows income statement summary for selected rival and build quarter', function () {
    [$student, , , $rivalFirm, $quarterOne] = cfxDrilldownSetup();

    cfxDrilldownComponent($student)
        ->call('selectRival', $rivalFirm->id)
        ->call('selectQuarter', $quarterOne->id)
        ->assertSee('Income Statement Summary')
        ->assertSee('Net Revenue')
        ->assertSee('1,175.00')
        ->assertSee('Total COGS')
        ->assertSee('530.00')
        ->assertSee('Operating Income')
        ->assertSee('440.00')
        ->assertSee('Interest Expense')
        ->assertSee('22.00')
        ->assertSee('Tax Expense')
        ->assertSee('80.00')
        ->assertSee('Net Income')
        ->assertSee('330.00');
});

it('shows balance sheet summary for selected rival and build quarter', function () {
    [$student, , , $rivalFirm, $quarterOne] = cfxDrilldownSetup();

    cfxDrilldownComponent($student)
        ->call('selectRival', $rivalFirm->id)
        ->call('selectQuarter', $quarterOne->id)
        ->assertSee('Balance Sheet Summary')
        ->assertSee('Cash')
        ->assertSee('900.00')
        ->assertSee('Inventory')
        ->assertSee('120.00')
        ->assertSee('Total Current Assets')
        ->assertSee('1,140.00')
        ->assertSee('Total Assets')
        ->assertSee('1,690.00')
        ->assertSee('Current Debt')
        ->assertSee('25.00')
        ->assertSee('Long-Term Debt')
        ->assertSee('300.00')
        ->assertSee('Total Liabilities')
        ->assertSee('540.00')
        ->assertSee('Equity')
        ->assertSee('1,150.00');
});

it('shows cash flow summary for selected rival and build quarter', function () {
    [$student, , , $rivalFirm, $quarterOne] = cfxDrilldownSetup();

    cfxDrilldownComponent($student)
        ->call('selectRival', $rivalFirm->id)
        ->call('selectQuarter', $quarterOne->id)
        ->assertSee('Cash Flow Summary')
        ->assertSee('Operating Cash Flow')
        ->assertSee('367.00')
        ->assertSee('Investing Cash Flow')
        ->assertSee('-165.00')
        ->assertSee('Financing Cash Flow')
        ->assertSee('125.00')
        ->assertSee('Ending Cash')
        ->assertSee('900.00');
});

it('shows notes summary and accounting policy election summary safely', function () {
    [$student, , , $rivalFirm, $quarterOne] = cfxDrilldownSetup();

    cfxDrilldownComponent($student)
        ->call('selectRival', $rivalFirm->id)
        ->call('selectQuarter', $quarterOne->id)
        ->assertSee('Notes Summary')
        ->assertSee('Note 2 Revenue/Rebate Summary')
        ->assertSee('35.00')
        ->assertSee('Note 3 Inventory Summary')
        ->assertSee('220.00')
        ->assertSee('Note 4 PP&E Summary')
        ->assertSee('175.00')
        ->assertSee('Note 5 Debt/Covenant Summary')
        ->assertSee('300.00')
        ->assertSee('Note 6 Commitments/Accruals Summary')
        ->assertSee('27.00')
        ->assertSee('Accounting Policy Election Summary')
        ->assertSee('Inventory: LIFO')
        ->assertSee('Depreciation: Straight Line');
});

it('shows safe missing result state without statement sections', function () {
    [$student] = cfxDrilldownSetup(withResult: false);

    cfxDrilldownComponent($student)
        ->assertSee('Result not available for the selected rival and quarter.')
        ->assertDontSee('Income Statement Summary')
        ->assertDontSee('Balance Sheet Summary')
        ->assertDontSee('Cash Flow Summary')
        ->assertDontSee('Notes Summary');
});

it('does not expose raw EngineResult payload or edit controls', function () {
    [$student] = cfxDrilldownSetup();

    cfxDrilldownComponent($student)
        ->assertDontSee('RAW-SECRET-DRILLDOWN')
        ->assertDontSee('raw_secret_token')
        ->assertDontSee('is_p1_rev')
        ->assertDontSee('notes_elections')
        ->assertDontSeeHtml('<input')
        ->assertDontSeeHtml('<textarea')
        ->assertDontSeeHtml('<select');
});

it('does not allow selecting current firm or other course firm through component state', function () {
    [$student, $course, $viewerFirm, , $quarterOne] = cfxDrilldownSetup();
    $otherCourseFirm = cfxDrilldownFirm(cfxDrilldownCourse(), 9, 'Outside Rival');
    cfxDrilldownResult($quarterOne, $otherCourseFirm, [
        'is_p1_rev' => 9999.0,
    ]);

    cfxDrilldownComponent($student)
        ->call('selectRival', $viewerFirm->id)
        ->assertDontSee('8,888.00')
        ->call('selectRival', $otherCourseFirm->id)
        ->assertDontSee('Outside Rival')
        ->assertDontSee('9,999.00');

    expect($viewerFirm->course_id)->toBe($course->id);
});

it('does not show adversarial quarter data even when selected directly', function () {
    [$student, , , $rivalFirm, , $quarterSeven] = cfxDrilldownSetup();

    cfxDrilldownComponent($student)
        ->call('selectRival', $rivalFirm->id)
        ->call('selectQuarter', $quarterSeven->id)
        ->assertDontSee('Quarter 7')
        ->assertDontSee('7,777.00');
});
