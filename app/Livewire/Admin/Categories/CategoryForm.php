<?php

namespace App\Livewire\Admin\Categories;

use App\Livewire\Concerns\AuthorizesCatalog;
use App\Livewire\Concerns\ManagesCategoryFields;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.admin')]
class CategoryForm extends Component
{
    use AuthorizesCatalog, ManagesCategoryFields;

    #[Locked]
    public ?Category $category = null;

    public function mount(?Category $category = null): void
    {
        if ($category?->exists) {
            $this->category = $category;
            $this->fillFrom($category);
        } else {
            $this->category = null;
        }
    }

    public function save(): void
    {
        $this->saveFields(
            fn (array $data) => $this->category
                ? $this->category->update($data)
                : $this->category = Category::create($data),
            $this->category?->image,
        );

        session()->flash('catalog-status', __('Category ":name" saved.', ['name' => $this->category->name]));

        $this->redirectRoute('admin.categories.index');
    }

    protected function slugQuery(): Builder
    {
        return Category::withTrashed();
    }

    protected function slugRule(): Unique
    {
        return Rule::unique('category', 'slug')->ignore($this->category?->id);
    }

    protected function recordId(): ?int
    {
        return $this->category?->id;
    }

    public function render(): View
    {
        return view('livewire.admin.categories.category-form')
            ->title($this->category ? __('Edit category') : __('New category'));
    }
}
