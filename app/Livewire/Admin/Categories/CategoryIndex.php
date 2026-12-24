<?php

namespace App\Livewire\Admin\Categories;

use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('Categories')]
class CategoryIndex extends Component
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
        $category = Category::findOrFail($id);
        $category->update(['status' => ! $category->status]);
    }

    /**
     * Soft delete a category together with its subcategories. Refused while
     * products still use it, so no product is left without a category.
     */
    public function delete(int $id): void
    {
        $category = Category::findOrFail($id);
        $products = $category->products()->count();

        if ($products > 0) {
            session()->now('catalog-error', __('":name" still has :count product(s). Move or delete them first.', [
                'name' => $category->name, 'count' => $products,
            ]));

            return;
        }

        DB::transaction(function () use ($category) {
            $category->subcategories()->delete();
            $category->delete();
        });

        session()->now('catalog-status', __('Category ":name" deleted.', ['name' => $category->name]));
    }

    public function render(): View
    {
        return view('livewire.admin.categories.category-index', [
            'categories' => Category::query()
                ->when($this->search !== '', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
                ->withCount(['subcategories', 'products'])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(20),
        ]);
    }
}
