<?php

namespace App\Services\Cfx;

use App\Models\CfxTargetAnalysisDraft;
use App\Models\Course;
use App\Models\Firm;
use App\Models\User;
use DomainException;
use InvalidArgumentException;
use Illuminate\Support\Collection;

class CfxTargetAnalysisWorkspaceService
{
    public const SECTION_WEAKNESS_SIGNALS = 'weakness_signals';
    public const SECTION_HIDDEN_VALUE = 'hidden_value';
    public const SECTION_ACCOUNTING_ELECTIONS = 'accounting_elections';
    public const SECTION_VALUATION_METHOD_ASSUMPTIONS = 'valuation_method_assumptions';

    private const MAX_SECTION_LENGTH = 5000;

    public function __construct(
        private readonly CfxStatementViewerService $statementViewerService,
    ) {}

    /**
     * @return array<string, string>
     */
    public function sections(): array
    {
        return [
            self::SECTION_WEAKNESS_SIGNALS => 'Weakness Signals',
            self::SECTION_HIDDEN_VALUE => 'Hidden Value',
            self::SECTION_ACCOUNTING_ELECTIONS => 'Accounting Elections',
            self::SECTION_VALUATION_METHOD_ASSUMPTIONS => 'Valuation Method and Assumptions',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function emptyAnalysis(): array
    {
        return array_fill_keys(array_keys($this->sections()), '');
    }

    public function canUseWorkspace(Course $course, Firm $viewerFirm, Firm $targetFirm): bool
    {
        if (! $this->statementViewerService->canViewRivalStatements($course)) {
            return false;
        }

        if ($viewerFirm->course_id !== $course->id || $targetFirm->course_id !== $course->id) {
            return false;
        }

        return $viewerFirm->id !== $targetFirm->id;
    }

    public function assertCanUseWorkspace(Course $course, Firm $viewerFirm, Firm $targetFirm): void
    {
        if (! $this->canUseWorkspace($course, $viewerFirm, $targetFirm)) {
            throw new DomainException('CFX target analysis is available only for disclosed rival firms in the same CFX course.');
        }
    }

    public function getDraft(Course $course, Firm $viewerFirm, Firm $targetFirm): ?CfxTargetAnalysisDraft
    {
        $this->assertCanUseWorkspace($course, $viewerFirm, $targetFirm);

        return CfxTargetAnalysisDraft::query()
            ->where('course_id', $course->id)
            ->where('viewer_firm_id', $viewerFirm->id)
            ->where('target_firm_id', $targetFirm->id)
            ->first();
    }

    /**
     * @return Collection<int, CfxTargetAnalysisDraft>
     */
    public function listDraftsForViewer(Course $course, Firm $viewerFirm): Collection
    {
        if (! $this->statementViewerService->canViewRivalStatements($course) || $viewerFirm->course_id !== $course->id) {
            return collect();
        }

        return CfxTargetAnalysisDraft::query()
            ->with('targetFirm')
            ->where('course_id', $course->id)
            ->where('viewer_firm_id', $viewerFirm->id)
            ->orderBy('updated_at')
            ->get();
    }

    public function getOrCreateDraft(Course $course, Firm $viewerFirm, Firm $targetFirm, ?User $actor = null): CfxTargetAnalysisDraft
    {
        $this->assertCanUseWorkspace($course, $viewerFirm, $targetFirm);

        return CfxTargetAnalysisDraft::query()->firstOrCreate(
            [
                'course_id' => $course->id,
                'viewer_firm_id' => $viewerFirm->id,
                'target_firm_id' => $targetFirm->id,
            ],
            [
                'analysis' => $this->emptyAnalysis(),
                'created_by_user_id' => $actor?->id,
                'updated_by_user_id' => $actor?->id,
            ],
        );
    }

    /**
     * @param array<string, mixed> $analysis
     */
    public function saveDraft(Course $course, Firm $viewerFirm, Firm $targetFirm, array $analysis, ?User $actor = null): CfxTargetAnalysisDraft
    {
        $draft = $this->getOrCreateDraft($course, $viewerFirm, $targetFirm, $actor);
        $existingAnalysis = is_array($draft->analysis) ? $draft->analysis : [];

        $draft->forceFill([
            'analysis' => $this->normalizeAnalysis(array_replace($existingAnalysis, $analysis)),
            'updated_by_user_id' => $actor?->id,
        ])->save();

        return $draft->refresh();
    }

    /**
     * @param array<string, mixed>|null $analysis
     * @return array<string, string>
     */
    public function normalizeAnalysis(?array $analysis): array
    {
        $analysis ??= [];
        $normalized = $this->emptyAnalysis();
        $unknownKeys = array_diff(array_keys($analysis), array_keys($this->sections()));

        if ($unknownKeys !== []) {
            throw new InvalidArgumentException('Unknown CFX target analysis section: '.array_values($unknownKeys)[0].'.');
        }

        foreach ($this->sections() as $key => $label) {
            $value = $analysis[$key] ?? '';

            if (! is_string($value)) {
                throw new InvalidArgumentException("{$label} must be text.");
            }

            $value = trim($value);

            if (strlen($value) > self::MAX_SECTION_LENGTH) {
                throw new InvalidArgumentException("{$label} must be ".self::MAX_SECTION_LENGTH.' characters or fewer.');
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }
}
