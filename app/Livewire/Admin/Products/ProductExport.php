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

#[Layout('layouts.admin')]
#[Title('Export products')]
class ProductExport extends Component
{
    use AuthorizesCatalog;

    private const CHOICES = ['category', 'brand', 'type', 'status'];

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $brand = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $status = '';

    public function render(): View
    {
        $filters = array_filter($this->only(self::CHOICES), fn (string $value) => $value !== '');
        $products = Product::query()->filter($filters);

        return view('livewire.admin.products.product-export', [
            'filters' => $filters,
            'count' => (clone $products)->count(),
            'withoutSku' => (clone $products)->whereNull('sku')->count(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'types' => ProductType::cases(),
        ]);
    }
}
