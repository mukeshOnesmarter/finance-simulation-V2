<?php

namespace App\Livewire\Admin\Courses\Wizard;

use App\Enums\CourseState;
use App\Models\Course;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\ScenarioDecisionCategory;
use App\Support\CourseWizard\CourseWizardNavigator;
use App\Support\CourseWizard\CourseWizardStateChecker;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class DecisionEnablementStep extends Component
{
    public Course $course;

    /**
     * @var array<int, array{id: int, quarter_number: int}>
     */
    public array $quarters = [];

    /**
     * @var array<int, array{id: int, code: string, display_name: string, sort_order: int}>
     */
    public array $categories = [];

    /**
     * @var array<int, array<int, array{enabled: bool, read_only: bool}>>
     */
    public array $matrix = [];

    public function mount(Course $course): mixed
    {
        $this->course = $course->load(['scenario.decisionCategories', 'quarters']);

        if (app(CourseWizardStateChecker::class)->shouldExitWizard($this->course)) {
            return $this->redirect(app(CourseWizardNavigator::class)->fallbackRoute(), navigate: false);
        }

        if ($this->course->state === CourseState::CREATED) {
            return $this->redirectRoute('admin.courses.wizard.quarters', ['course' => $this->course], navigate: false);
        }

        if (! in_array($this->course->state, [CourseState::QUARTERS_CONFIGURED, CourseState::DECISIONS_CONFIGURED], true)) {
            return $this->redirectRoute('admin.courses.wizard.industry', ['course' => $this->course], navigate: false);
        }

        $this->quarters = $this->course->quarters()
            ->orderBy('quarter_number')
            ->get(['id', 'quarter_number'])
            ->map(fn ($quarter): array => [
                'id' => $quarter->id,
                'quarter_number' => $quarter->quarter_number,
            ])
            ->all();

        $this->categories = $this->course->scenario->decisionCategories()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'code', 'display_name', 'sort_order'])
            ->map(fn (ScenarioDecisionCategory $category): array => [
                'id' => $category->id,
                'code' => $category->code,
                'display_name' => $category->display_name,
                'sort_order' => $category->sort_order,
            ])
            ->all();

        $this->matrix = $this->initialMatrix();

        return null;
    }

    public function save()
    {
        $data = $this->validate();

        foreach ($this->quarters as $quarter) {
            foreach ($this->categories as $category) {
                $quarterNumber = $quarter['quarter_number'];
                $categoryId = $category['id'];
                $cell = $data['matrix'][$quarterNumber][$categoryId];

                CourseQuarterDecisionEnabled::query()->updateOrCreate(
                    [
                        'course_id' => $this->course->id,
                        'quarter_number' => $quarterNumber,
                        'scenario_decision_category_id' => $categoryId,
                    ],
                    [
                        'enabled' => (bool) $cell['enabled'],
                        'read_only' => (bool) $cell['read_only'],
                    ]
                );
            }
        }

        if ($this->course->refresh()->state === CourseState::QUARTERS_CONFIGURED) {
            $this->course->advanceToDecisionsConfigured(auth()->user(), 'Decision enablement configured');
        }

        return $this->redirectRoute('admin.courses.wizard.industry', ['course' => $this->course], navigate: false);
    }

    public function render()
    {
        return view('livewire.admin.courses.wizard.decision-enablement-step');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'matrix' => ['required', 'array'],
        ];

        foreach ($this->quarters as $quarter) {
            foreach ($this->categories as $category) {
                $quarterNumber = $quarter['quarter_number'];
                $categoryId = $category['id'];
                $rules["matrix.{$quarterNumber}.{$categoryId}.enabled"] = ['required', 'boolean'];
                $rules["matrix.{$quarterNumber}.{$categoryId}.read_only"] = ['required', 'boolean'];
            }
        }

        return $rules;
    }

    /**
     * @return array<int, array<int, array{enabled: bool, read_only: bool}>>
     */
    private function initialMatrix(): array
    {
        $saved = $this->course->decisionEnablements()
            ->get(['quarter_number', 'scenario_decision_category_id', 'enabled', 'read_only'])
            ->keyBy(fn (CourseQuarterDecisionEnabled $enablement): string => $this->matrixKey(
                $enablement->quarter_number,
                $enablement->scenario_decision_category_id,
            ));

        $hasSavedRows = $saved->isNotEmpty();
        $matrix = [];

        foreach ($this->quarters as $quarter) {
            foreach ($this->categories as $category) {
                $quarterNumber = $quarter['quarter_number'];
                $categoryId = $category['id'];
                $enablement = $saved->get($this->matrixKey($quarterNumber, $categoryId));
                $enabled = $hasSavedRows
                    ? (bool) ($enablement?->enabled ?? false)
                    : $this->isUnlockedByDefault($quarterNumber, $category['code']);

                $matrix[$quarterNumber][$categoryId] = [
                    'enabled' => $enabled,
                    'read_only' => (bool) ($enablement?->read_only ?? false),
                ];
            }
        }

        return $matrix;
    }

    private function matrixKey(int $quarterNumber, int $categoryId): string
    {
        return $quarterNumber.':'.$categoryId;
    }

    private function isUnlockedByDefault(int $quarterNumber, string $categoryCode): bool
    {
        if ($categoryCode === 'certification') {
            return false;
        }

        return in_array($categoryCode, $this->defaultUnlockedCategoryCodes($quarterNumber), true);
    }

    /**
     * @return array<int, string>
     */
    private function defaultUnlockedCategoryCodes(int $quarterNumber): array
    {
        if ($quarterNumber === 1) {
            return ['forecasting', 'pricing'];
        }

        if ($quarterNumber === 2) {
            return ['forecasting', 'pricing', 'sourcing', 'production'];
        }

        if ($quarterNumber === 3) {
            return ['forecasting', 'pricing', 'sourcing', 'production', 'marketing', 'quality', 'logistics'];
        }

        return ['forecasting', 'pricing', 'sourcing', 'production', 'marketing', 'quality', 'logistics', 'notes_elections'];
    }
}

