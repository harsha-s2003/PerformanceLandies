<?php

namespace App\Livewire\Admin\Subcategories;

use App\Livewire\Concerns\AuthorizesCatalog;
use App\Livewire\Concerns\ManagesCategoryFields;
use App\Models\Category;
use App\Models\CategorySubcategory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.admin')]
class SubcategoryForm extends Component
{
    use AuthorizesCatalog, ManagesCategoryFields {
        rules as categoryFieldRules;
    }

    #[Locked]
    public ?CategorySubcategory $subcategory = null;

    /** The parent category. */
    public string $category_id = '';

    public function mount(?CategorySubcategory $subcategory = null): void
    {
        if ($subcategory?->exists) {
            $this->subcategory = $subcategory;
            $this->category_id = (string) $subcategory->category_id;
            $this->fillFrom($subcategory);

            return;
        }

        $this->subcategory = null;

        // "Add subcategory" from a category's list arrives with ?category=ID.
        $this->category_id = (string) (Category::find(request()->integer('category'))?->id ?? '');
    }

    public function updatedCategoryId(): void
    {
        $this->resetValidation(['category_id', 'slug']);
        $this->updatedName();
    }

    public function save(): void
    {
        $this->saveFields($this->persist(...), $this->subcategory?->image);

        session()->flash('catalog-status', __('Subcategory ":name" saved.', ['name' => $this->subcategory->name]));

        $this->redirectRoute('admin.subcategories.index', ['category' => $this->subcategory->category_id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persist(array $data): void
    {
        DB::transaction(function () use ($data) {
            if (! $this->subcategory) {
                $this->subcategory = CategorySubcategory::create($data);

                return;
            }

            $this->subcategory->update($data);

            // Moved to another parent: its products must be in that parent too.
            if ($this->subcategory->wasChanged('category_id')) {
                $this->subcategory->category()->firstOrFail()->products()
                    ->syncWithoutDetaching($this->subcategory->products()->withTrashed()->pluck('products.id'));
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', Rule::exists('category', 'id')->whereNull('deleted_at')],
            ...$this->categoryFieldRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['category_id' => __('parent category')];
    }

    protected function slugQuery(): Builder
    {
        return CategorySubcategory::withTrashed()->where('category_id', (int) $this->category_id);
    }

    protected function slugRule(): Unique
    {
        return Rule::unique('category_subcategory', 'slug')
            ->where('category_id', (int) $this->category_id)
            ->ignore($this->subcategory?->id);
    }

    protected function recordId(): ?int
    {
        return $this->subcategory?->id;
    }

    public function render(): View
    {
        return view('livewire.admin.subcategories.subcategory-form', [
            'categories' => Category::orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'status']),
        ])->title($this->subcategory ? __('Edit subcategory') : __('New subcategory'));
    }
}
