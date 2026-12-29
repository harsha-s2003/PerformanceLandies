<?php

namespace App\Livewire\Admin\Products\Concerns;

use App\Models\Category;
use App\Models\CategorySubcategory;
use App\Models\Product;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;

/**
 * No category, one or several categories, each with optional subcategories.
 */
trait ManagesProductCategories
{
    /** @var array<int, string> */
    public array $categoryIds = [];

    /** @var array<int, string> */
    public array $subcategoryIds = [];

    protected function loadCategories(Product $product): void
    {
        $this->categoryIds = array_map(strval(...), $product->categories->modelKeys());
        $this->subcategoryIds = array_map(strval(...), $product->subcategories->modelKeys());
    }

    /**
     * Unticking a category also unticks its subcategories.
     */
    public function updatedCategoryIds(): void
    {
        $allowed = $this->subcategories->flatten()->map(fn ($subcategory) => (string) $subcategory->id)->all();

        $this->subcategoryIds = array_values(array_intersect($this->subcategoryIds, $allowed));
        $this->resetValidation(['categoryIds', 'subcategoryIds']);
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'status']);
    }

    /**
     * Subcategories of the ticked categories, grouped by category id.
     *
     * @return Collection<int, Collection<int, CategorySubcategory>>
     */
    #[Computed]
    public function subcategories(): Collection
    {
        return CategorySubcategory::whereIn('category_id', $this->categoryIds)
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'category_id', 'name', 'status'])
            ->groupBy('category_id');
    }

    /**
     * @return array<string, mixed>
     */
    protected function categoryRules(): array
    {
        return [
            'categoryIds' => ['array'],
            'categoryIds.*' => ['integer', Rule::exists('category', 'id')->whereNull('deleted_at')],
            'subcategoryIds' => ['array'],
            'subcategoryIds.*' => ['integer', $this->subcategoryOfChosenCategories()],
        ];
    }

    private function subcategoryOfChosenCategories(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $subcategory = CategorySubcategory::find($value);

            if (! $subcategory) {
                $fail(__('A selected subcategory does not exist.'));
            } elseif (! in_array($subcategory->category_id, array_map(intval(...), $this->categoryIds), true)) {
                $fail(__('The subcategory ":name" does not belong to a selected category.', ['name' => $subcategory->name]));
            }
        };
    }
}
