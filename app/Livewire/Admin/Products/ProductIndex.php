<?php

namespace App\Livewire\Admin\Products;

use App\Enums\PermissionName;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class ProductIndex extends Component
{
    public function mount(): void
    {
        $this->authorizeProductAccess();
    }

    public function render()
    {
        return view('livewire.admin.products.product-index', [
            'products' => Product::query()
                ->withCount('scenarios')
                ->orderBy('code')
                ->get(),
        ]);
    }

    private function authorizeProductAccess(): void
    {
        $user = Auth::user();

        abort_unless(
            $user?->can(PermissionName::PRODUCTS_MANAGE->value)
                || $user?->can(PermissionName::PLATFORM_MANAGE->value),
            403
        );
    }
}
