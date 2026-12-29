<?php

namespace App\Livewire\Admin;

use App\Enums\StockStatus;
use App\Enums\UserRole;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CategorySubcategory;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('Admin Dashboard')]
class AdminDashboard extends Component
{
    protected function greeting(): string
    {
        $hour = now()->hour;

        return match (true) {
            $hour < 12 => __('Good morning'),
            $hour < 18 => __('Good afternoon'),
            default => __('Good evening'),
        };
    }

    /**
     * Headline numbers, all counted live.
     *
     * @return array<int, array{label: string, value: int, note: string, url: string|null}>
     */
    #[Computed]
    public function kpis(): array
    {
        $lastWeek = now()->subWeek();
        $newProducts = Product::where('created_at', '>=', $lastWeek)->count();
        $newCustomers = User::where('role', UserRole::Customer)->where('created_at', '>=', $lastWeek)->count();

        return [
            [
                'label' => __('Products'),
                'value' => Product::count(),
                'note' => trans_choice('{0} No new this week|{1} :count new this week|[2,*] :count new this week', $newProducts),
                'url' => route('admin.products.index'),
            ],
            [
                'label' => __('Categories'),
                'value' => Category::count(),
                'note' => trans_choice(':count subcategory|:count subcategories', CategorySubcategory::count()),
                'url' => route('admin.categories.index'),
            ],
            [
                'label' => __('Brands'),
                'value' => Brand::count(),
                'note' => trans_choice(':count tag|:count tags', Tag::count()),
                'url' => route('admin.brands.index'),
            ],
            [
                'label' => __('Customers'),
                'value' => User::where('role', UserRole::Customer)->count(),
                'note' => trans_choice('{0} No new this week|{1} :count new this week|[2,*] :count new this week', $newCustomers),
                'url' => null,
            ],
        ];
    }

    /**
     * Things to fix, each linking to the list that shows them.
     *
     * @return array<int, array{count: int, label: string, detail: string, url: string, urgent: bool}>
     */
    #[Computed]
    public function attention(): array
    {
        $stock = fn () => Inventory::whereHas('product');

        return [
            [
                'count' => $stock()->where('stock_status', StockStatus::OutOfStock)->count(),
                'label' => __('Out of stock'),
                'detail' => __('Customers cannot buy these.'),
                'url' => route('admin.inventory.index', ['stock' => 'out_of_stock']),
                'urgent' => true,
            ],
            [
                'count' => $stock()->lowStock()->count(),
                'label' => __('Low stock'),
                'detail' => __('At or under the low stock amount.'),
                'url' => route('admin.inventory.index', ['stock' => 'low']),
                'urgent' => false,
            ],
            [
                'count' => Product::where('published', false)->count(),
                'label' => __('Not published'),
                'detail' => __('Saved, but hidden from the shop.'),
                'url' => route('admin.products.index', ['status' => 'draft']),
                'urgent' => false,
            ],
            [
                'count' => Product::whereDoesntHave('categories')->count(),
                'label' => __('No category'),
                'detail' => __('Hard to find in the shop.'),
                'url' => route('admin.products.index', ['category' => 'none']),
                'urgent' => false,
            ],
        ];
    }

    /**
     * The categories with the most products.
     *
     * @return Collection<int, Category>
     */
    #[Computed]
    public function topCategories(): Collection
    {
        return Category::withCount('products')->orderByDesc('products_count')->orderBy('name')->limit(8)->get();
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function recentProducts(): Collection
    {
        return Product::with(['primaryImage', 'inventory', 'categories'])->latest('id')->limit(6)->get();
    }

    /**
     * The most recently registered customers (live data).
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function recentCustomers(): Collection
    {
        return User::where('role', UserRole::Customer)
            ->latest()
            ->limit(5)
            ->get(['id', 'name', 'email', 'created_at']);
    }

    public function render(): View
    {
        return view('livewire.admin.admin-dashboard', [
            'greeting' => $this->greeting(),
        ]);
    }
}
