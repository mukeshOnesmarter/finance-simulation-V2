<?php

namespace App\Livewire\Admin\Products;

use App\Enums\PermissionName;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class ProductShow extends Component
{
    public Product $product;

    public function mount(Product $product): void
    {
        $this->authorizeProductAccess();

        $this->product = $product->load(['scenarios' => fn ($query) => $query->orderBy('code')]);
    }

    public function render()
    {
        return view('livewire.admin.products.product-show');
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
