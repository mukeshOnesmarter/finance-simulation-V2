<?php

namespace App\Livewire\Admin\Courses\Wizard;

use App\Enums\CourseState;
use App\Models\Course;
use App\Models\ScenarioParameter;
use App\Support\CourseWizard\CourseWizardNavigator;
use App\Support\CourseWizard\CourseWizardStateChecker;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class IndustryConfigurationStep extends Component
{
    private const DEFAULT_GDP_GROWTH = 5.0;

    private const DEFAULT_GDP_DRIFT = 0.5;

    public Course $course;

    public string|float|int|null $gdp_growth = null;

    public string|float|int|null $gdp_drift = null;

    public string $demand_profile = 'stable_growth';

    public bool $prehistoryRequested = false;

    public ?string $prehistoryRequestedAt = null;

    public ?string $prehistoryRequestedByUserId = null;

    public function mount(Course $course): mixed
    {
        $this->course = $course->load(['scenario.parameters']);

        if (app(CourseWizardStateChecker::class)->shouldExitWizard($this->course)) {
            return $this->redirect(app(CourseWizardNavigator::class)->fallbackRoute(), navigate: false);
        }

        if ($this->course->state === CourseState::CREATED) {
            return $this->redirectRoute('admin.courses.wizard.quarters', ['course' => $this->course], navigate: false);
        }

        if ($this->course->state === CourseState::QUARTERS_CONFIGURED) {
            return $this->redirectRoute('admin.courses.wizard.decisions', ['course' => $this->course], navigate: false);
        }

        if (! in_array($this->course->state, [CourseState::DECISIONS_CONFIGURED, CourseState::DEMAND_GENERATED], true)) {
            return $this->redirectRoute('admin.courses.wizard.faculty', ['course' => $this->course], navigate: false);
        }

        $config = $this->course->industry_config ?? [];

        $this->gdp_growth = $config['gdp_growth'] ?? $this->scenarioParameterValue('gdp_growth_default', self::DEFAULT_GDP_GROWTH);
        $this->gdp_drift = $config['gdp_drift'] ?? $this->scenarioParameterValue('gdp_drift_default', self::DEFAULT_GDP_DRIFT);
        $this->demand_profile = $config['demand_profile'] ?? 'stable_growth';

        return null;
    }

    public function requestPrehistory(): void
    {
        $this->prehistoryRequested = true;
        $this->prehistoryRequestedAt = now()->toISOString();
        $this->prehistoryRequestedByUserId = (string) auth()->id();
    }

    public function save()
    {
        $data = $this->validate();

        $industryConfig = [
            'gdp_growth' => (float) $data['gdp_growth'],
            'gdp_drift' => (float) $data['gdp_drift'],
            'demand_profile' => $data['demand_profile'],
        ];

        if ($this->prehistoryRequested) {
            $industryConfig['prehistory'] = [
                'requested' => true,
                'requested_at' => $this->prehistoryRequestedAt ?? now()->toISOString(),
                'requested_by_user_id' => $this->prehistoryRequestedByUserId ?? (string) auth()->id(),
            ];
        }

        $this->course->forceFill([
            'industry_config' => $industryConfig,
        ])->save();

        if ($this->course->refresh()->state === CourseState::DECISIONS_CONFIGURED) {
            $this->course->advanceToDemandGenerated(auth()->user(), 'Industry configuration saved and pre-history placeholder recorded');
        }

        return $this->redirectRoute('admin.courses.wizard.faculty', ['course' => $this->course], navigate: false);
    }

    public function render()
    {
        return view('livewire.admin.courses.wizard.industry-configuration-step', [
            'demandProfiles' => $this->demandProfiles(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'gdp_growth' => ['required', 'numeric'],
            'gdp_drift' => ['required', 'numeric'],
            'demand_profile' => ['required', 'in:'.implode(',', array_keys($this->demandProfiles()))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function demandProfiles(): array
    {
        // Additional profiles can be added later if admin demand warrants it.
        return [
            'stable_growth' => 'Stable Growth',
            'mature_market' => 'Mature Market',
            'boom_bust_recovery' => 'Boom Bust Recovery',
            'recession' => 'Recession',
        ];
    }

    private function scenarioParameterValue(string $key, float $fallback): float
    {
        $parameter = $this->course->scenario->parameters
            ->first(fn (ScenarioParameter $parameter): bool => $parameter->parameter_key === $key);

        $value = $parameter?->parameter_value;

        if (is_array($value) && array_key_exists('value', $value)) {
            return (float) $value['value'];
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        return $fallback;
    }
}
