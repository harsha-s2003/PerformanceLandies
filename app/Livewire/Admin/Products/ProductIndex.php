<?php

namespace App\Livewire\Admin\Products;

use App\Enums\ProductType;
use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\Brand;
use App\Models\Category;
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

    /** Bulk actions that only set columns. */
    private const BULK_UPDATES = [
        'publish' => ['published' => true],
        'unpublish' => ['published' => false],
        'activate' => ['status' => true],
        'deactivate' => ['status' => false],
    ];

    #[Url(except: '')]
    public string $search = '';

    /** A category id, or "none" for products without one. */
    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $brand = '';

    #[Url(except: '')]
    public string $type = '';

    /** in_stock, out_of_stock or low. */
    #[Url(except: '')]
    public string $stock = '';

    /** published, draft, active or inactive. */
    #[Url(except: '')]
    public string $status = '';

    /** @var array<int, string> Ids ticked on the current page. */
    public array $selected = [];

    public string $bulkAction = '';

    public function updated(string $property): void
    {
        if (in_array($property, Product::FILTERS, true)) {
            $this->resetPage();
        }
    }

    /**
     * Never leave products ticked that are no longer on screen.
     */
    public function updatedPaginators(): void
    {
        $this->selected = [];
    }

    public function clearFilters(): void
    {
        $this->reset(Product::FILTERS);
        $this->resetPage();
    }

    public function toggleStatus(int $id): void
    {
        $product = Product::findOrFail($id);
        $product->update(['status' => ! $product->status]);
    }

    /**
     * Soft delete: everything that belongs to the product stays in the database.
     */
    public function delete(int $id): void
    {
        $product = Product::findOrFail($id);
        $product->delete();
        $this->selected = array_values(array_diff($this->selected, [(string) $id]));

        session()->now('catalog-status', __('Product ":name" deleted.', ['name' => $product->name]));
    }

    public function applyBulkAction(): void
    {
        if ($this->bulkAction === 'export' && $this->selected !== []) {
            $this->redirectRoute('admin.products.export.download', ['ids' => implode(',', array_map(intval(...), $this->selected))]);
            $this->reset('selected', 'bulkAction');

            return;
        }

        $query = Product::whereKey(array_map(intval(...), $this->selected));

        $count = match (true) {
            $this->selected === [] => 0,
            $this->bulkAction === 'delete' => $query->delete(),
            isset(self::BULK_UPDATES[$this->bulkAction]) => $query->update(self::BULK_UPDATES[$this->bulkAction]),
            default => 0,
        };

        if ($count === 0) {
            session()->now('catalog-error', __('Tick at least one product and choose an action.'));

            return;
        }

        session()->now('catalog-status', $this->bulkAction === 'delete'
            ? trans_choice(':count product deleted.|:count products deleted.', $count)
            : trans_choice(':count product updated.|:count products updated.', $count));

        $this->reset('selected', 'bulkAction');
    }

    public function render(): View
    {
        $products = Product::query()->filter($this->only(Product::FILTERS))
            ->with(['categories', 'subcategories', 'primaryImage', 'inventory'])
            ->withCount('variants')
            ->latest('id')
            ->paginate(20);

        return view('livewire.admin.products.product-index', [
            'products' => $products,
            'filtered' => collect(Product::FILTERS)->contains(fn (string $filter) => $this->{$filter} !== ''),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'types' => ProductType::cases(),
        ]);
    }
}
