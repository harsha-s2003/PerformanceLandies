<?php

namespace App\Livewire\Admin\Products\Concerns;

use App\Models\Brand;
use App\Models\Product;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;

/**
 * Choosing brands and tags. A typed name that does not exist yet is kept
 * with a null id and only created when the product is saved.
 */
trait ManagesProductTerms
{
    /** @var array<int, array{id: int|null, name: string}> */
    #[Locked]
    public array $brands = [];

    /** @var array<int, array{id: int|null, name: string}> */
    #[Locked]
    public array $tags = [];

    public string $brandSearch = '';

    public string $tagSearch = '';

    protected function loadTerms(Product $product): void
    {
        $this->brands = $product->brands->map(fn (Brand $brand) => $brand->only('id', 'name'))->all();
        $this->tags = $product->tags->map(fn (Tag $tag) => $tag->only('id', 'name'))->all();
    }

    /**
     * @return class-string<Brand|Tag>
     */
    private function termModel(string $type): string
    {
        return match ($type) {
            'brand' => Brand::class,
            'tag' => Tag::class,
        };
    }

    /**
     * Up to 8 existing brands or tags matching the search, not chosen yet.
     *
     * @return Collection<int, Brand>|Collection<int, Tag>
     */
    public function termSuggestions(string $type): Collection
    {
        $search = trim($this->{"{$type}Search"});

        return $this->termModel($type)::query()
            ->whereNotIn('id', array_filter(array_column($this->{"{$type}s"}, 'id')))
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name']);
    }

    public function selectTerm(string $type, int $id): void
    {
        $term = $this->termModel($type)::find($id);

        if ($term) {
            $this->pushTerm($type, $term->id, $term->name);
        }
    }

    /**
     * Add what was typed: the existing brand or tag with that name, or a new one.
     */
    public function addTerm(string $type): void
    {
        $name = trim($this->{"{$type}Search"});
        $this->resetValidation("{$type}Search");

        if ($name === '') {
            return;
        }

        if (mb_strlen($name) > 255) {
            $this->addError("{$type}Search", __('This name is too long.'));

            return;
        }

        $term = $this->termModel($type)::where('name', $name)->first();

        $this->pushTerm($type, $term?->id, $term->name ?? $name);
    }

    public function removeTerm(string $type, int $index): void
    {
        $this->termModel($type);

        unset($this->{"{$type}s"}[$index]);
        $this->{"{$type}s"} = array_values($this->{"{$type}s"});
    }

    private function pushTerm(string $type, ?int $id, string $name): void
    {
        $chosen = array_map(mb_strtolower(...), array_column($this->{"{$type}s"}, 'name'));

        if (! in_array(mb_strtolower($name), $chosen, true)) {
            $this->{"{$type}s"}[] = ['id' => $id, 'name' => $name];
        }

        $this->{"{$type}Search"} = '';
    }
}
