<?php

namespace App\Livewire\Admin\Products;

use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('Products')]
class ProductIndex extends Component
{
    use AuthorizesCatalog, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function toggleStatus(int $id): void
    {
        $product = Product::findOrFail($id);
        $product->update(['status' => ! $product->status]);
    }

    /**
     * Soft delete: the product's images and variants stay in the database.
     */
    public function delete(int $id): void
    {
        $product = Product::findOrFail($id);
        $product->delete();

        session()->now('catalog-status', __('Product ":name" deleted.', ['name' => $product->name]));
    }

    public function render(): View
    {
        return view('livewire.admin.products.product-index', [
            'products' => Product::query()
                ->when($this->search !== '', fn ($q) => $q->whereAny(['name', 'sku'], 'like', "%{$this->search}%"))
                ->with(['category', 'subcategory', 'primaryImage'])
                ->withCount('variants')
                ->latest('id')
                ->paginate(20),
        ]);
    }
}
