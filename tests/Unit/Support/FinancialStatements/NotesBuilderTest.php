<?php

use App\Support\FinancialStatements\NotesBuilder;

function notesBuilderValues(array $overrides = []): array
{
    return array_merge([
        'n2_r1_p1' => 100.0,
        'n2_r1_p2' => 110.0,
        'n2_r2_p1' => 120.0,
        'n2_r2_p2' => 130.0,
        'n2_r3_p1' => 140.0,
        'n2_r3_p2' => 150.0,
        'n2_rebate_open' => 20.0,
        'n2_rebate_added' => 30.0,
        'n2_rebate_paid' => 15.0,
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
        'n4_tech_gross' => 80.0,
        'n4_tech_depr' => 10.0,
        'n4_tech_net' => 70.0,
        'n4_dc_gross' => 60.0,
        'n4_dc_depr' => 5.0,
        'n4_dc_net' => 55.0,
        'n4_cwip' => 12.0,
        'n4_disposal_nbv' => 7.0,
        'n4_disposal_proc' => 9.0,
        'n4_disposal_gain' => 2.0,
        'n4_util_rate' => 0.87,
        'n5_balance' => 300.0,
        'n5_rate' => 0.08,
        'n5_limit' => 500.0,
        'n5_auto_draw' => 22.0,
        'n5_draw_rate' => 0.12,
        'n5_mat_y1' => 35.0,
        'n5_mat_y2' => 45.0,
        'n5_mat_beyond' => 220.0,
        'n5_cov_curr' => 1.5,
        'n5_cov_de' => 2.5,
        'n5_cov_margin' => 0.3,
        'n5_cov_interest' => 4.2,
        'n5_cov_cash' => 75.0,
        'n5_int_recon' => 18.0,
        'n6_supplier' => 90.0,
        'n6_po_fob' => 80.0,
        'n6_lease' => 70.0,
        'n6_war_open' => 10.0,
        'n6_war_exp' => 25.0,
        'n6_war_paid' => 8.0,
        'n6_war_close' => 27.0,
        'n6_sl_open' => 11.0,
        'n6_sl_exp' => 24.0,
        'n6_sl_paid' => 9.0,
        'n6_sl_close' => 26.0,
        'n6_exc_open' => 12.0,
        'n6_exc_acc' => 23.0,
        'n6_exc_paid' => 10.0,
        'n6_exc_close' => 25.0,
    ], $overrides);
}

function notesLine(array $notes, string $label): float
{
    foreach ($notes['notes'] as $note) {
        foreach ($note['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                if ($row['label'] === $label) {
                    return $row['value'];
                }
            }
        }
    }

    throw new RuntimeException("Line {$label} not found.");
}

it('builds Note 2 and computes closing rebate liability', function () {
    $notes = app(NotesBuilder::class)->build(notesBuilderValues());

    expect(notesLine($notes, 'R1 P1 Revenue'))->toBe(100.0)
        ->and(notesLine($notes, 'Closing Rebate Liability'))->toBe(35.0);
});

it('builds Note 3 and computes total inventory disclosure', function () {
    $notes = app(NotesBuilder::class)->build(notesBuilderValues());

    expect(notesLine($notes, 'Raw Materials'))->toBe(40.0)
        ->and(notesLine($notes, 'Total Inventory Disclosure'))->toBe(220.0);
});

it('builds Note 4 and preserves utilization rate', function () {
    $notes = app(NotesBuilder::class)->build(notesBuilderValues());

    expect(notesLine($notes, 'Manufacturing Net'))->toBe(175.0)
        ->and(notesLine($notes, 'Utilization Rate'))->toBe(0.87);
});

it('builds Note 5 debt and covenant values', function () {
    $notes = app(NotesBuilder::class)->build(notesBuilderValues());

    expect(notesLine($notes, 'Debt Balance'))->toBe(300.0)
        ->and(notesLine($notes, 'Interest Coverage Covenant'))->toBe(4.2)
        ->and(notesLine($notes, 'Interest Reconciliation'))->toBe(18.0);
});

it('builds Note 6 warranty service-level and excise roll-forwards', function () {
    $notes = app(NotesBuilder::class)->build(notesBuilderValues());

    expect(notesLine($notes, 'Closing Warranty Reserve'))->toBe(27.0)
        ->and(notesLine($notes, 'Closing SL Accrual'))->toBe(26.0)
        ->and(notesLine($notes, 'Closing Excise Accrual'))->toBe(25.0);
});

it('handles missing result keys as zero for rendering safety', function () {
    $notes = app(NotesBuilder::class)->build([
        'n2_rebate_open' => 5.0,
    ]);

    expect(notesLine($notes, 'Opening Rebate Liability'))->toBe(5.0)
        ->and(notesLine($notes, 'Closing Rebate Liability'))->toBe(5.0)
        ->and(notesLine($notes, 'Total Inventory Disclosure'))->toBe(0.0);
});

it('does not mutate input results', function () {
    $results = notesBuilderValues();
    $original = $results;

    app(NotesBuilder::class)->build($results);

    expect($results)->toBe($original);
});
