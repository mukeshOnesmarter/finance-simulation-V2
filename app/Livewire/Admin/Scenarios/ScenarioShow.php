<?php

namespace App\Livewire\Admin\Scenarios;

use App\Enums\PermissionName;
use App\Models\Scenario;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class ScenarioShow extends Component
{
    public Scenario $scenario;

    public function mount(Scenario $scenario): void
    {
        $this->authorizeScenarioAccess();

        $this->scenario = $scenario->load([
            'product',
            'parameters' => fn ($query) => $query->orderBy('parameter_key'),
            'decisionCategories' => fn ($query) => $query->orderBy('sort_order')->orderBy('code'),
            'kpiDefinitions' => fn ($query) => $query->orderBy('sort_order')->orderBy('code'),
        ]);
    }

    public function render()
    {
        return view('livewire.admin.scenarios.scenario-show');
    }

    public function formatParameterValue(mixed $value): string
    {
        if (is_array($value) && array_key_exists('value', $value) && count($value) === 1) {
            return is_scalar($value['value']) || $value['value'] === null
                ? (string) $value['value']
                : $this->prettyJson($value['value']);
        }

        return $this->prettyJson($value);
    }

    public function prettyJson(mixed $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '';
    }

    private function authorizeScenarioAccess(): void
    {
        $user = Auth::user();

        abort_unless(
            $user?->can(PermissionName::SCENARIOS_MANAGE->value)
                || $user?->can(PermissionName::PLATFORM_MANAGE->value),
            403
        );
    }
}
