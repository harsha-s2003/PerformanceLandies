<?php

namespace App\Livewire\Admin\Subcategories;

use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\Category;
use App\Models\CategorySubcategory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('Subcategories')]
class SubcategoryIndex extends Component
{
    use AuthorizesCatalog, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    /** Show only one category's subcategories. */
    #[Url(except: '')]
    public string $category = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function toggleStatus(int $id): void
    {
        $subcategory = CategorySubcategory::findOrFail($id);
        $subcategory->update(['status' => ! $subcategory->status]);
    }

    public function delete(int $id): void
    {
        $subcategory = CategorySubcategory::findOrFail($id);
        $products = $subcategory->products()->count();

        if ($products > 0) {
            session()->now('catalog-error', __('":name" still has :count product(s). Move or delete them first.', [
                'name' => $subcategory->name, 'count' => $products,
            ]));

            return;
        }

        $subcategory->delete();

        session()->now('catalog-status', __('Subcategory ":name" deleted.', ['name' => $subcategory->name]));
    }

    public function render(): View
    {
        return view('livewire.admin.subcategories.subcategory-index', [
            'categories' => Category::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'subcategories' => CategorySubcategory::query()
                ->when($this->category !== '', fn ($q) => $q->where('category_id', (int) $this->category))
                ->when($this->search !== '', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
                ->with('category')
                ->withCount('products')
                ->orderBy('category_id')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(20),
        ]);
    }
}
