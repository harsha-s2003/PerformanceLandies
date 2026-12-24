<?php

namespace App\Livewire\Admin\Subcategories;

use App\Livewire\Concerns\AuthorizesCatalog;
use App\Livewire\Concerns\ManagesCategoryFields;
use App\Models\Category;
use App\Models\CategorySubcategory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.admin')]
class SubcategoryForm extends Component
{
    use AuthorizesCatalog, ManagesCategoryFields;

    #[Locked]
    public Category $category;

    #[Locked]
    public ?CategorySubcategory $subcategory = null;

    public function mount(Category $category, ?CategorySubcategory $subcategory = null): void
    {
        $this->category = $category;

        if ($subcategory?->exists) {
            abort_unless($subcategory->category_id === $category->id, 404);

            $this->subcategory = $subcategory;
            $this->fillFrom($subcategory);
        } else {
            $this->subcategory = null;
        }
    }

    public function save(): void
    {
        $this->saveFields(
            fn (array $data) => $this->subcategory
                ? $this->subcategory->update($data)
                : $this->subcategory = $this->category->subcategories()->create($data),
            $this->subcategory?->image,
        );

        session()->flash('catalog-status', __('Subcategory ":name" saved.', ['name' => $this->subcategory->name]));

        $this->redirectRoute('admin.subcategories.index', $this->category);
    }

    protected function slugQuery(): Builder
    {
        return CategorySubcategory::withTrashed()->where('category_id', $this->category->id);
    }

    protected function slugRule(): Unique
    {
        return Rule::unique('category_subcategory', 'slug')
            ->where('category_id', $this->category->id)
            ->ignore($this->subcategory?->id);
    }

    protected function recordId(): ?int
    {
        return $this->subcategory?->id;
    }

    public function render(): View
    {
        return view('livewire.admin.subcategories.subcategory-form')
            ->title($this->subcategory ? __('Edit subcategory') : __('New subcategory'));
    }
}
