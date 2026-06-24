<?php

namespace App\Livewire\Student\Decisions;

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class DecisionWorkspace extends Component
{
    public Course $course;

    public CourseQuarter $quarter;

    public Enrollment $enrollment;

    public Firm $firm;

    /** @var array<string, array<string, mixed>> */
    public array $decisionValues = [];

    public function mount(Course $course, CourseQuarter $quarter): void
    {
        $user = Auth::user();

        abort_unless($user?->hasRole(RoleName::STUDENT->value), 403);
        abort_unless($course->state === CourseState::ACTIVE, 403);
        abort_unless($quarter->course_id === $course->id, 403);
        abort_unless($quarter->state === CourseQuarterState::OPEN, 403);

        $enrollment = $user->enrollments()
            ->where('course_id', $course->id)
            ->whereIn('state', [EnrollmentState::ASSIGNED->value, EnrollmentState::ACTIVE->value])
            ->with(['assignedFirm'])
            ->first();

        abort_unless($enrollment !== null, 403);
        abort_unless($enrollment->assignedFirm !== null, 403);

        $this->course = $course->load(['institution', 'scenario.product', 'scenario.parameters']);
        $this->quarter = $quarter;
        $this->enrollment = $enrollment;
        $this->firm = $enrollment->assignedFirm;
        $this->initializeDecisionValues();
    }

    public function render()
    {
        $enabledCategories = $this->enabledCategories();

        return view('livewire.student.decisions.decision-workspace', [
            'enabledCategories' => $enabledCategories,
            'scenarioParameterDefaults' => $this->scenarioParameterDefaults(),
            'decisionRows' => $this->decisionRows($enabledCategories),
        ]);
    }

    public function saveDraft(string $categoryCode): void
    {
        $this->persistDecision($categoryCode, false);
        $this->dispatch('decision-saved', category: $categoryCode);
    }

    public function submitDecision(string $categoryCode): void
    {
        $this->persistDecision($categoryCode, true);
        $this->dispatch('decision-submitted', category: $categoryCode);
    }

    private function persistDecision(string $categoryCode, bool $submit): FirmQuarterDecision
    {
        $enablement = $this->editableEnablement($categoryCode);
        $values = $this->validatedDecisionValues($enablement);
        $student = Auth::user();

        $attributes = [
            'decisions' => $values,
        ];

        if ($submit) {
            $attributes['submitted_at'] = now();
            $attributes['submitted_by_user_id'] = $student?->id;
        } else {
            $attributes['submitted_at'] = null;
            $attributes['submitted_by_user_id'] = null;
        }

        $decision = FirmQuarterDecision::query()->updateOrCreate(
            [
                'course_quarter_id' => $this->quarter->id,
                'firm_id' => $this->firm->id,
                'category' => $categoryCode,
            ],
            $attributes,
        );

        $activity = activity('decision_state')
            ->performedOn($decision)
            ->withProperties([
                'course_id' => $this->course->id,
                'course_quarter_id' => $this->quarter->id,
                'firm_id' => $this->firm->id,
                'category' => $categoryCode,
                'source' => $submit ? 'submit' : 'draft',
            ]);

        if ($student !== null) {
            $activity->causedBy($student);
        }

        $activity->log($submit ? 'decision submitted' : 'decision draft saved');

        return $decision;
    }

    private function editableEnablement(string $categoryCode): CourseQuarterDecisionEnabled
    {
        $this->course->refresh();
        $this->quarter->refresh();

        if ($this->course->state !== CourseState::ACTIVE) {
            throw ValidationException::withMessages([
                "decisionValues.{$categoryCode}" => 'Course is not active.',
            ]);
        }

        if ($this->quarter->course_id !== $this->course->id || $this->quarter->state !== CourseQuarterState::OPEN) {
            throw ValidationException::withMessages([
                "decisionValues.{$categoryCode}" => 'Quarter is not open for decisions.',
            ]);
        }

        $enablement = CourseQuarterDecisionEnabled::query()
            ->where('course_id', $this->course->id)
            ->where('quarter_number', $this->quarter->quarter_number)
            ->whereHas('scenarioDecisionCategory', fn ($query) => $query->where('code', $categoryCode))
            ->with('scenarioDecisionCategory')
            ->first();

        if ($enablement === null || ! $enablement->enabled) {
            throw ValidationException::withMessages([
                "decisionValues.{$categoryCode}" => 'Decision category is not enabled for this quarter.',
            ]);
        }

        // read_only is intentionally enforced defensively for future prior-quarter context,
        // training defaults, and faculty-staged categories even when today's UI rarely sets it.
        if ($enablement->read_only) {
            throw ValidationException::withMessages([
                "decisionValues.{$categoryCode}" => 'Decision category is read only.',
            ]);
        }

        return $enablement;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedDecisionValues(CourseQuarterDecisionEnabled $enablement): array
    {
        $category = $enablement->scenarioDecisionCategory;
        $categoryCode = (string) $category->code;
        $fields = collect(data_get($category->input_fields, 'fields', []));
        $submitted = $this->decisionValues[$categoryCode] ?? [];
        $allowedKeys = $fields->pluck('key')->filter()->values()->all();
        $unknownKeys = array_values(array_diff(array_keys($submitted), $allowedKeys));
        $errors = [];
        $validated = [];

        foreach ($unknownKeys as $unknownKey) {
            $errors["decisionValues.{$categoryCode}.{$unknownKey}"] = 'Unknown decision field.';
        }

        foreach ($fields as $field) {
            $key = (string) ($field['key'] ?? '');

            if ($key === '') {
                continue;
            }

            $required = $field['required'] ?? true;
            $value = $submitted[$key] ?? null;

            if ($required && ($value === null || $value === '')) {
                $errors["decisionValues.{$categoryCode}.{$key}"] = 'This field is required.';
                continue;
            }

            if (! $required && ($value === null || $value === '')) {
                continue;
            }

            $type = $field['type'] ?? 'text';

            if (in_array($type, ['number', 'percentage'], true)) {
                if (! is_numeric($value)) {
                    $errors["decisionValues.{$categoryCode}.{$key}"] = 'This field must be numeric.';
                    continue;
                }

                $numericValue = $this->normalizeNumericValue($value);
                $min = data_get($field, 'validation.min');
                $max = data_get($field, 'validation.max');

                if ($min !== null && $numericValue < $min) {
                    $errors["decisionValues.{$categoryCode}.{$key}"] = "This field must be at least {$min}.";
                    continue;
                }

                if ($max !== null && $numericValue > $max) {
                    $errors["decisionValues.{$categoryCode}.{$key}"] = "This field must be at most {$max}.";
                    continue;
                }

                $validated[$key] = $numericValue;
                continue;
            }

            if ($type === 'dropdown') {
                $allowedValues = $field['allowed_values'] ?? [];

                if (! in_array($value, $allowedValues, true)) {
                    $errors["decisionValues.{$categoryCode}.{$key}"] = 'Selected value is invalid.';
                    continue;
                }

                $validated[$key] = $value;
                continue;
            }

            $validated[$key] = $value;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $validated;
    }

    private function normalizeNumericValue(mixed $value): int|float
    {
        $stringValue = (string) $value;

        return str_contains($stringValue, '.') ? (float) $stringValue : (int) $stringValue;
    }

    private function initializeDecisionValues(): void
    {
        $defaults = $this->scenarioParameterDefaults();

        foreach ($this->enabledCategories() as $enablement) {
            $category = $enablement->scenarioDecisionCategory;
            $categoryCode = (string) $category->code;
            $existingDecision = FirmQuarterDecision::query()
                ->where('course_quarter_id', $this->quarter->id)
                ->where('firm_id', $this->firm->id)
                ->where('category', $categoryCode)
                ->first();
            $values = [];

            foreach (data_get($category->input_fields, 'fields', []) as $field) {
                $key = $field['key'] ?? null;

                if ($key === null) {
                    continue;
                }

                $values[$key] = data_get($existingDecision?->decisions, $key, $this->defaultForField($field, $defaults));
            }

            $this->decisionValues[$categoryCode] = $values;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function scenarioParameterDefaults(): array
    {
        return $this->course->scenario->parameters
            ->mapWithKeys(function ($parameter): array {
                return [$parameter->parameter_key => data_get($parameter->parameter_value, 'value', $parameter->parameter_value)];
            })
            ->all();
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $parameterDefaults
     */
    private function defaultForField(array $field, array $parameterDefaults): mixed
    {
        if (array_key_exists('default_from_parameter', $field)) {
            return data_get($parameterDefaults, $field['default_from_parameter']);
        }

        return $field['default'] ?? null;
    }

    /**
     * @param Collection<int, CourseQuarterDecisionEnabled> $enabledCategories
     * @return Collection<string, FirmQuarterDecision>
     */
    private function decisionRows(Collection $enabledCategories): Collection
    {
        $categoryCodes = $enabledCategories
            ->map(fn (CourseQuarterDecisionEnabled $enablement): ?string => $enablement->scenarioDecisionCategory?->code)
            ->filter()
            ->values()
            ->all();

        return FirmQuarterDecision::query()
            ->where('course_quarter_id', $this->quarter->id)
            ->where('firm_id', $this->firm->id)
            ->whereIn('category', $categoryCodes)
            ->get()
            ->keyBy('category');
    }

    /**
     * @return Collection<int, CourseQuarterDecisionEnabled>
     */
    private function enabledCategories(): Collection
    {
        return CourseQuarterDecisionEnabled::query()
            ->where('course_id', $this->course->id)
            ->where('quarter_number', $this->quarter->quarter_number)
            ->where('enabled', true)
            ->with('scenarioDecisionCategory')
            ->get()
            ->sortBy(fn (CourseQuarterDecisionEnabled $enablement): int => $enablement->scenarioDecisionCategory?->sort_order ?? PHP_INT_MAX)
            ->values();
    }
}
