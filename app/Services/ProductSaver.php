<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Product;
use App\Models\Tag;
use App\Support\UniqueSlug;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Saves a product with everything that belongs to it as one unit. It is all
 * written in a single database transaction: if any step fails, every row is
 * rolled back and the files uploaded by this save are deleted.
 *
 * Callers must pass data that is already validated.
 */
class ProductSaver
{
    public const DISK = 'public';

    /** @var array<int, string> Files stored by the current save. */
    private array $uploaded = [];

    /** @var array<int, string> Files to delete once the current save is committed. */
    private array $obsolete = [];

    /**
     * Only the parts present in $related are touched; saved rows change only
     * when their values do.
     *
     * @param  Product|null  $product  null to create, or the product to update
     * @param  array<string, mixed>  $data  products table columns
     * @param  array{
     *     categories?: array<int, int>,
     *     subcategories?: array<int, int>,
     *     images?: array{new?: array<string, UploadedFile|string>, alt_texts?: array<int|string, ?string>, removed?: array<int, int>, order?: array<int, int|string>, primary?: int|string|null},
     *     attributes?: array{rows?: array<int, array<string, mixed>>, removed?: array<int, int>},
     *     inventory?: array<string, mixed>,
     *     variants?: array{rows?: array<int, array<string, mixed>>, removed?: array<int, int>},
     *     brands?: array<int, array{id: ?int, name: string}>,
     *     tags?: array<int, array{id: ?int, name: string}>,
     * }  $related  rows carry an `id` (null for a new one); images are named by saved id or by their key in `new`, where a string is a link to a picture to fetch later
     */
    public function save(?Product $product, array $data, array $related = [], ?Closure $afterSave = null): Product
    {
        $this->uploaded = $this->obsolete = [];

        try {
            $product = DB::transaction(function () use ($product, $data, $related, $afterSave) {
                // The product row first, so there is a product id.
                if ($product) {
                    $product = Product::lockForUpdate()->findOrFail($product->id);
                    $product->update($data);
                } else {
                    $product = Product::create($data);
                }

                if (isset($related['categories'])) {
                    $product->categories()->sync($related['categories']);
                }

                if (isset($related['subcategories'])) {
                    $product->subcategories()->sync($related['subcategories']);
                }

                if (isset($related['images'])) {
                    $this->saveImages($product, $related['images']);
                }

                if (isset($related['attributes'])) {
                    $this->saveAttributes($product, $related['attributes']);
                }

                // Every product has exactly one stock record of its own.
                $product->inventory()->firstOrNew()->fill($related['inventory'] ?? [])->save();

                if (isset($related['variants'])) {
                    $this->saveRows($product, 'variants', 'sku', $related['variants']);
                }

                if (isset($related['brands'])) {
                    $product->brands()->sync($this->termIds(Brand::class, $related['brands']));
                }

                if (isset($related['tags'])) {
                    $product->tags()->sync($this->termIds(Tag::class, $related['tags']));
                }

                // Part of the same transaction: both happen or neither.
                if ($afterSave) {
                    $afterSave($product);
                }

                return $product;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($this->uploaded);

            throw $e;
        }

        // Old files go only after the commit, so a rollback never loses one.
        Storage::disk(self::DISK)->delete($this->obsolete);

        return $product;
    }

    /**
     * @param  array<string, mixed>  $images
     */
    private function saveImages(Product $product, array $images): void
    {
        foreach ($product->images()->whereKey($images['removed'] ?? [])->get() as $image) {
            if ($image->image_path !== null) {
                $this->obsolete[] = $image->image_path;
            }

            $image->delete();
        }

        /** @var array<int|string, Model> $byKey */
        $byKey = $product->images()->get()->keyBy('id')->all();

        foreach ($images['new'] ?? [] as $key => $file) {
            // Only a link so far: the file is fetched after the import.
            if (is_string($file)) {
                $byKey[$key] = $product->images()->make(['original_url' => $file]);

                continue;
            }

            $path = $file->store('products', self::DISK)
                ?: throw new RuntimeException('A product image could not be stored.');
            $this->uploaded[] = $path;

            $byKey[$key] = $product->images()->make(['image_path' => $path]);
        }

        // Images missing from `order` (added elsewhere meanwhile) go last.
        $order = array_filter($images['order'] ?? [], fn ($key) => isset($byKey[$key]));
        $keys = array_values(array_unique([...$order, ...array_keys($byKey)]));

        // Exactly one primary image whenever there are any: the chosen one,
        // else the current one, else the first.
        $primary = $images['primary'] ?? null;

        if ($primary === null || ! isset($byKey[$primary])) {
            $current = array_filter($keys, fn ($key) => $byKey[$key]->is_primary);
            $primary = reset($current) ?: ($keys[0] ?? null);
        }

        foreach ($keys as $position => $key) {
            $values = ['sort_order' => $position, 'is_primary' => (string) $key === (string) $primary];

            if (array_key_exists($key, $images['alt_texts'] ?? [])) {
                $values['alt_text'] = $images['alt_texts'][$key];
            }

            $byKey[$key]->fill($values)->save();
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function saveAttributes(Product $product, array $attributes): void
    {
        $attributes['rows'] = array_map(
            fn (array $row, int $position) => $row + ['sort_order' => $position],
            $attributes['rows'] ?? [],
            array_keys($attributes['rows'] ?? []),
        );

        $this->saveRows($product, 'productAttributes', 'attribute_name', $attributes);
    }

    /**
     * Delete, update and create the rows of a hasMany relation.
     *
     * @param  string  $unique  a column with a unique index
     * @param  array<string, mixed>  $changes
     */
    private function saveRows(Product $product, string $relation, string $unique, array $changes): void
    {
        $product->{$relation}()->whereKey($changes['removed'] ?? [])->delete();

        $rows = $changes['rows'] ?? [];

        /** @var Collection<int, Model> $existing */
        $existing = $product->{$relation}()->get()->keyBy('id');

        foreach ($rows as $row) {
            if ($row['id'] && ! $existing->has($row['id'])) {
                throw ValidationException::withMessages([
                    $relation === 'variants' ? 'variants' : 'specs' => __('":name" was deleted by someone else. Reload the page and try again.', [
                        'name' => $row['variant_name'] ?? $row['attribute_name'],
                    ]),
                ]);
            }
        }

        // When two rows swap SKUs (or names), writing them one by one would
        // hit the unique index, so values that move are parked first.
        $newValues = array_map(fn (array $row) => mb_strtolower((string) $row[$unique]), $rows);

        foreach ($rows as $row) {
            $current = $row['id'] ? $existing->get($row['id']) : null;

            if ($current && $current->{$unique} !== $row[$unique] && in_array(mb_strtolower((string) $current->{$unique}), $newValues, true)) {
                $current->update([$unique => 'moving-'.Str::uuid()]);
            }
        }

        foreach ($rows as $row) {
            $values = array_diff_key($row, ['id' => 1]);

            $row['id']
                ? $existing->get($row['id'])->update($values)
                : $product->{$relation}()->create($values);
        }
    }

    /**
     * Ids of the chosen brands or tags, creating the ones that are new.
     *
     * @param  class-string<Brand|Tag>  $model
     * @param  array<int, array{id: ?int, name: string}>  $terms
     * @return array<int, int>
     */
    private function termIds(string $model, array $terms): array
    {
        $ids = [];

        foreach ($terms as $term) {
            $found = ($term['id'] ? $model::find($term['id']) : null)
                ?? $model::where('name', $term['name'])->first()
                ?? $model::create([
                    'name' => $term['name'],
                    'slug' => UniqueSlug::make($model::query(), $term['name']) ?: 'item-'.Str::lower(Str::random(8)),
                ]);

            $ids[] = $found->id;
        }

        return $ids;
    }
}
