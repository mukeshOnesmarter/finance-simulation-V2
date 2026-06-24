<?php

namespace App\Services\Cfx;

use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Support\FinancialStatements\BalanceSheetBuilder;
use App\Support\FinancialStatements\CashFlowStatementBuilder;
use App\Support\FinancialStatements\IncomeStatementBuilder;
use App\Support\FinancialStatements\NotesBuilder;
use DomainException;
use Illuminate\Support\Collection;

class CfxStatementViewerService
{
    public function __construct(
        private readonly CfxTransitionService $transitionService,
        private readonly CfxScenarioConfigService $scenarioConfigService,
        private readonly CfxPhaseService $phaseService,
        private readonly IncomeStatementBuilder $incomeStatementBuilder,
        private readonly BalanceSheetBuilder $balanceSheetBuilder,
        private readonly CashFlowStatementBuilder $cashFlowStatementBuilder,
        private readonly NotesBuilder $notesBuilder,
    ) {}

    public function canViewRivalStatements(Course $course): bool
    {
        $course->loadMissing('scenario');

        return $this->scenarioConfigService->isCfx(
            $this->scenarioConfigService->fromScenario($course->scenario),
        ) && $this->transitionService->hasBuildDisclosureOccurred($course);
    }

    public function assertCanViewRivalStatements(Course $course): void
    {
        if (! $this->canViewRivalStatements($course)) {
            throw new DomainException('CFX rival statements are available only after build disclosure.');
        }
    }

    /**
     * @return Collection<int, Firm>
     */
    public function getRivalFirms(Course $course, Firm $currentFirm): Collection
    {
        if (! $this->canViewRivalStatements($course) || $currentFirm->course_id !== $course->id) {
            return collect();
        }

        return $course->firms()
            ->whereKeyNot($currentFirm->id)
            ->orderBy('firm_number')
            ->get();
    }

    /**
     * @return Collection<int, CourseQuarter>
     */
    public function getDisclosedQuarters(Course $course): Collection
    {
        if (! $this->canViewRivalStatements($course)) {
            return collect();
        }

        $phaseConfig = $this->scenarioConfigService->getPhaseConfigForScenario($course->scenario);

        return $course->quarters()
            ->orderBy('quarter_number')
            ->get()
            ->filter(fn (CourseQuarter $quarter): bool => $this->phaseService->isBuildPhase($quarter->quarter_number, $phaseConfig))
            ->values();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRivalSummary(Course $course, Firm $currentFirm): array
    {
        $disclosedQuarterIds = $this->getDisclosedQuarters($course)->pluck('id');

        return $this->getRivalFirms($course, $currentFirm)
            ->map(function (Firm $firm) use ($disclosedQuarterIds): array {
                $result = EngineResult::query()
                    ->with('courseQuarter')
                    ->where('firm_id', $firm->id)
                    ->whereIn('course_quarter_id', $disclosedQuarterIds)
                    ->get()
                    ->sortByDesc(fn (EngineResult $result): int => $result->courseQuarter->quarter_number)
                    ->first();

                return $this->summaryRow($firm, $result);
            })
            ->values()
            ->all();
    }

    public function getDisclosedResult(Course $course, Firm $viewerFirm, Firm $targetFirm, CourseQuarter $quarter): ?EngineResult
    {
        if (! $this->canViewRivalStatements($course)) {
            return null;
        }

        if ($viewerFirm->course_id !== $course->id || $targetFirm->course_id !== $course->id || $quarter->course_id !== $course->id) {
            return null;
        }

        if ($viewerFirm->id === $targetFirm->id) {
            return null;
        }

        $phaseConfig = $this->scenarioConfigService->getPhaseConfigForScenario($course->scenario);
        if (! $this->phaseService->isBuildPhase($quarter->quarter_number, $phaseConfig)) {
            return null;
        }

        return EngineResult::query()
            ->where('course_quarter_id', $quarter->id)
            ->where('firm_id', $targetFirm->id)
            ->first();
    }

    /**
     * @return array<string, array<int, array{label: string, value: float|string|null}>>
     */
    public function getDisclosedStatementSummary(Course $course, Firm $viewerFirm, Firm $targetFirm, CourseQuarter $quarter): array
    {
        $result = $this->getDisclosedResult($course, $viewerFirm, $targetFirm, $quarter);

        if ($result === null) {
            return [];
        }

        $results = $result->results ?? [];
        $incomeStatement = $this->incomeStatementBuilder->build($result);
        $balanceSheet = $this->balanceSheetBuilder->build($result);
        $cashFlowStatement = $this->cashFlowStatementBuilder->build($result);
        $notes = $this->notesBuilder->build($result);

        return [
            'income_statement' => $this->rowsFromStatement($incomeStatement['sections'], [
                'Net Revenue',
                'Total COGS',
                'Gross Profit',
                'Total Operating Expenses',
                'Operating Income',
                'Interest Expense',
                'Tax Expense',
                'Net Income',
            ]),
            'balance_sheet' => $this->rowsFromStatement($balanceSheet['sections'], [
                'Cash and Equivalents',
                'Inventory',
                'Total Current Assets',
                'Total Assets',
                'Current Portion of Long-Term Debt',
                'Long-Term Debt',
                'Total Liabilities',
                'Total Equity',
            ], [
                'Cash and Equivalents' => 'Cash',
                'Current Portion of Long-Term Debt' => 'Current Debt',
                'Long-Term Debt' => 'Long-Term Debt',
                'Total Equity' => 'Equity',
            ]),
            'cash_flow' => $this->rowsFromStatement($cashFlowStatement['sections'], [
                'Net Cash Provided by Operating Activities',
                'Net Cash Used in Investing Activities',
                'Net Cash Provided by Financing Activities',
                'Ending Cash',
            ], [
                'Net Cash Provided by Operating Activities' => 'Operating Cash Flow',
                'Net Cash Used in Investing Activities' => 'Investing Cash Flow',
                'Net Cash Provided by Financing Activities' => 'Financing Cash Flow',
            ]),
            'notes' => array_values(array_filter([
                $this->noteRow($notes, 'Note 2 Revenue/Rebate Summary', 'Closing Rebate Liability'),
                $this->noteRow($notes, 'Note 3 Inventory Summary', 'Total Inventory Disclosure'),
                $this->noteRow($notes, 'Note 4 PP&E Summary', 'Manufacturing Net'),
                $this->noteRow($notes, 'Note 5 Debt/Covenant Summary', 'Debt Balance'),
                $this->noteRow($notes, 'Note 6 Commitments/Accruals Summary', 'Closing Warranty Reserve'),
                $this->accountingPolicyRow($results),
            ])),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summaryRow(Firm $firm, ?EngineResult $result): array
    {
        $results = $result?->results ?? [];

        return [
            'firm_id' => $firm->id,
            'firm_name' => $firm->name,
            'latest_disclosed_quarter_number' => $result?->courseQuarter?->quarter_number,
            'latest_disclosed_net_revenue' => $result === null ? null : $this->value($results, 'is_p1_rev') + $this->value($results, 'is_p2_rev'),
            'latest_disclosed_net_income' => $result === null ? null : $this->value($results, 'cf_net_income'),
            'latest_disclosed_cash' => $result === null ? null : $this->value($results, 'bs_cash'),
            'latest_disclosed_debt' => $result === null ? null : $this->value($results, 'n5_balance'),
            'latest_disclosed_current_ratio' => $result === null ? null : $this->value($results, 'n5_cov_curr'),
            'result_available' => $result !== null,
        ];
    }

    /**
     * @param array<string, mixed> $results
     */
    private function value(array $results, string $key): float
    {
        return (float) ($results[$key] ?? 0.0);
    }

    /**
     * @param array<int, array{title: string, rows: array<int, array{label: string, value: float, key?: string, total?: bool}>}> $sections
     * @param array<int, string> $labels
     * @param array<string, string> $renames
     * @return array<int, array{label: string, value: float|string|null}>
     */
    private function rowsFromStatement(array $sections, array $labels, array $renames = []): array
    {
        $rows = [];

        foreach ($labels as $label) {
            $row = $this->findStatementRow($sections, $label);

            if ($row !== null) {
                $rows[] = [
                    'label' => $renames[$label] ?? $label,
                    'value' => $row['value'],
                ];
            }
        }

        return $rows;
    }

    /**
     * @param array<int, array{title: string, rows: array<int, array{label: string, value: float, key?: string, total?: bool}>}> $sections
     * @return array{label: string, value: float, key?: string, total?: bool}|null
     */
    private function findStatementRow(array $sections, string $label): ?array
    {
        foreach ($sections as $section) {
            foreach ($section['rows'] as $row) {
                if ($row['label'] === $label) {
                    return $row;
                }
            }
        }

        return null;
    }

    /**
     * @param array{notes: array<int, array{title: string, sections: array<int, array{title: string, rows: array<int, array{label: string, value: float, key?: string, computed?: bool}>}>}>} $notes
     * @return array{label: string, value: float|string|null}|null
     */
    private function noteRow(array $notes, string $summaryLabel, string $rowLabel): ?array
    {
        foreach ($notes['notes'] as $note) {
            foreach ($note['sections'] as $section) {
                foreach ($section['rows'] as $row) {
                    if ($row['label'] === $rowLabel) {
                        return [
                            'label' => $summaryLabel,
                            'value' => $row['value'],
                        ];
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $results
     * @return array{label: string, value: string}|null
     */
    private function accountingPolicyRow(array $results): ?array
    {
        $elections = $results['notes_elections'] ?? null;

        if (! is_array($elections)) {
            return null;
        }

        $parts = [];
        foreach ([
            'inv_method' => 'Inventory',
            'depr_method' => 'Depreciation',
            'sl_class' => 'Service level',
            'proc_terms' => 'Procurement',
        ] as $key => $label) {
            if (isset($elections[$key]) && $elections[$key] !== '') {
                $parts[] = $label.': '.$elections[$key];
            }
        }

        if (isset($elections['warranty_rate']) && $elections['warranty_rate'] !== '') {
            $parts[] = 'Warranty rate: '.number_format((float) $elections['warranty_rate'], 4);
        }

        if ($parts === []) {
            return null;
        }

        return [
            'label' => 'Accounting Policy Election Summary',
            'value' => implode('; ', $parts),
        ];
    }
}
