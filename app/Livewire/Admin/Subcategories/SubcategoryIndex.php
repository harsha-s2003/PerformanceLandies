<?php

namespace App\Livewire\Admin\Subcategories;

use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('Subcategories')]
class SubcategoryIndex extends Component
{
    use AuthorizesCatalog, WithPagination;

    #[Locked]
    public Category $category;

    public function toggleStatus(int $id): void
    {
        $subcategory = $this->category->subcategories()->findOrFail($id);
        $subcategory->update(['status' => ! $subcategory->status]);
    }

    public function delete(int $id): void
    {
        $subcategory = $this->category->subcategories()->findOrFail($id);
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
            'subcategories' => $this->category->subcategories()
                ->withCount('products')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(20),
        ]);
    }
}
