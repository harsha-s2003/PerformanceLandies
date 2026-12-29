<?php

namespace App\Livewire\Admin\Terms;

use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\Brand;
use App\Models\Tag;
use App\Support\UniqueSlug;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * List, add, edit and delete screen shared by brands and tags, which have
 * the same fields (name and slug).
 */
#[Layout('layouts.admin')]
abstract class TermIndex extends Component
{
    use AuthorizesCatalog, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public string $name = '';

    public string $slug = '';

    #[Locked]
    public bool $slugEdited = false;

    /** Id of the row being edited; null while adding. */
    #[Locked]
    public ?int $editingId = null;

    /** @return class-string<Brand|Tag> */
    abstract protected function model(): string;

    /** @return array{singular: string, plural: string} */
    abstract protected function labels(): array;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedName(): void
    {
        if (! $this->slugEdited) {
            $this->slug = UniqueSlug::make($this->model()::query(), $this->name, $this->editingId);
        }
    }

    public function updatedSlug(): void
    {
        $this->slug = Str::slug($this->slug);
        $this->slugEdited = $this->slug !== '';
        $this->updatedName();
    }

    public function edit(int $id): void
    {
        $term = $this->model()::findOrFail($id);

        $this->resetValidation();
        $this->editingId = $term->id;
        $this->name = $term->name;
        $this->slug = $term->slug;
        $this->slugEdited = true;
    }

    public function cancel(): void
    {
        $this->reset('name', 'slug', 'slugEdited', 'editingId');
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->name = trim($this->name);

        if ($this->slug === '') {
            $this->updatedName();
        }

        $table = (new ($this->model()))->getTable();

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique($table, 'name')->ignore($this->editingId)],
            'slug' => [
                'required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique($table, 'slug')->ignore($this->editingId),
            ],
        ], ['slug.regex' => __('Use only lowercase letters, numbers and single dashes.')]);

        try {
            $this->editingId
                ? $this->model()::findOrFail($this->editingId)->update($data)
                : $this->model()::create($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('This name or slug was just taken. Choose another one.')]);
        }

        $this->cancel();
        session()->now('catalog-status', __(':type ":name" saved.', ['type' => $this->labels()['singular'], 'name' => $data['name']]));
    }

    /**
     * Products keep existing; they only lose this brand or tag.
     */
    public function delete(int $id): void
    {
        $term = $this->model()::findOrFail($id);
        $term->delete();

        if ($this->editingId === $id) {
            $this->cancel();
        }

        session()->now('catalog-status', __(':type ":name" deleted.', ['type' => $this->labels()['singular'], 'name' => $term->name]));
    }

    public function render(): View
    {
        return view('livewire.admin.terms.term-index', [
            'labels' => $this->labels(),
            'terms' => $this->model()::query()
                ->when($this->search !== '', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
                ->withCount('products')
                ->orderBy('name')
                ->paginate(20),
        ])->title($this->labels()['plural']);
    }
}
