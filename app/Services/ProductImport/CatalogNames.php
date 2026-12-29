<?php

namespace App\Services\ProductImport;

use App\Models\Brand;
use App\Models\Category;
use App\Models\CategorySubcategory;
use App\Models\Tag;
use App\Support\UniqueSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Finds categories, brands and tags by name, ignoring capitals, and creates
 * those that do not exist yet. Remembers what it found.
 */
class CatalogNames
{
    /** @var array<string, array<string, int>> list => lowercase name => id */
    private array $ids = [];

    public function category(string $name, bool $create = false): ?int
    {
        return $this->find('categories', Category::query(), Category::withTrashed(), $name, $create);
    }

    public function subcategory(int $categoryId, string $name, bool $create = false): ?int
    {
        return $this->find(
            "subcategories of {$categoryId}",
            CategorySubcategory::query()->where('category_id', $categoryId),
            CategorySubcategory::withTrashed()->where('category_id', $categoryId),
            $name,
            $create,
            ['category_id' => $categoryId],
        );
    }

    public function brand(string $name): ?int
    {
        return $this->find('brands', Brand::query(), Brand::query(), $name, false);
    }

    public function tag(string $name): ?int
    {
        return $this->find('tags', Tag::query(), Tag::query(), $name, false);
    }

    /**
     * @param  Builder<Model>  $query
     * @param  Builder<Model>  $slugs  everything that holds a slug, deleted rows too
     * @param  array<string, mixed>  $values
     */
    private function find(string $list, Builder $query, Builder $slugs, string $name, bool $create, array $values = []): ?int
    {
        $this->ids[$list] ??= (clone $query)->orderByDesc('id')->pluck('id', 'name')
            ->mapWithKeys(fn (int $id, string $name) => [mb_strtolower(trim($name)) => $id])->all();

        $key = mb_strtolower($name);

        if (! isset($this->ids[$list][$key]) && $create) {
            $this->ids[$list][$key] = $query->getModel()->newQuery()->create($values + [
                'name' => $name,
                'slug' => UniqueSlug::make($slugs, $name) ?: 'item-'.Str::lower(Str::random(8)),
            ])->getKey();
        }

        return $this->ids[$list][$key] ?? null;
    }
}
