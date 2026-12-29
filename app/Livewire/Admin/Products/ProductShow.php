<?php

namespace App\Livewire\Admin\Products;

use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Read-only page with everything stored for one product.
 */
#[Layout('layouts.admin')]
class ProductShow extends Component
{
    use AuthorizesCatalog;

    #[Locked]
    public Product $product;

    public function mount(Product $product): void
    {
        $this->product = $product;
    }

    public function render(): View
    {
        $this->product->load([
            'categories', 'subcategories', 'images', 'productAttributes', 'inventory', 'variants', 'brands', 'tags',
        ]);

        return view('livewire.admin.products.product-show')->title($this->product->name);
    }
}
