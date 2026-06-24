<?php

namespace App\Livewire\Admin\Scenarios;

use App\Enums\PermissionName;
use App\Models\Product;
use App\Models\Scenario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class ScenarioIndex extends Component
{
    public string $productFilter = 'all';

    public string $activeFilter = 'all';

    public function mount(): void
    {
        $this->authorizeScenarioAccess();
    }

    public function render()
    {
        return view('livewire.admin.scenarios.scenario-index', [
            'products' => Product::query()->orderBy('code')->get(),
            'scenarios' => Scenario::query()
                ->with('product')
                ->when($this->productFilter !== 'all', fn (Builder $query) => $query->where('product_id', $this->productFilter))
                ->when($this->activeFilter === 'active', fn (Builder $query) => $query->where('scenarios.active', true))
                ->when($this->activeFilter === 'inactive', fn (Builder $query) => $query->where('scenarios.active', false))
                ->join('products', 'products.id', '=', 'scenarios.product_id')
                ->orderBy('products.code')
                ->orderBy('scenarios.code')
                ->select('scenarios.*')
                ->get(),
        ]);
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

