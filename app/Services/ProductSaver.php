<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Saves a product with its images and variants as one unit. Everything is
 * written in a single database transaction: if any step fails, all rows are
 * rolled back and the files uploaded by this save are deleted.
 *
 * Callers must pass data that is already validated.
 */
class ProductSaver
{
    private const DISK = 'public';

    /**
     * @param  Product|null  $product  null to create, or the product to update
     * @param  array<string, mixed>  $data  products table columns
     * @param  array{
     *     new?: array<string, array{file: UploadedFile, alt_text: ?string}>,
     *     alt_texts?: array<int, ?string>,
     *     removed?: array<int, int>,
     *     primary?: int|string|null,
     * }  $images  `alt_texts` and `removed` refer to saved image ids; `primary` is a saved image id or a key of `new`
     * @param  array{
     *     rows?: array<int, array{id: ?int, variant_name: string, sku: string, size: ?string, color: ?string, price: ?string, sale_price: ?string, status: bool}>,
     *     removed?: array<int, int>,
     * }  $variants
     */
    public function save(?Product $product, array $data, array $images = [], array $variants = []): Product
    {
        $uploaded = [];
        $obsolete = [];

        try {
            $product = DB::transaction(function () use ($product, $data, $images, $variants, &$uploaded, &$obsolete) {
                // 1. The product row first, so there is a product id.
                if ($product) {
                    $product = Product::lockForUpdate()->findOrFail($product->id);
                    $product->update($data);
                } else {
                    $product = Product::create($data);
                }

                // 2. Image files, then their rows. 3. Variants.
                $this->saveImages($product, $images, $uploaded, $obsolete);
                $this->saveVariants($product, $variants);

                return $product;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($uploaded);

            throw $e;
        }

        // Old files go only after the commit, so a rollback never loses one.
        Storage::disk(self::DISK)->delete($obsolete);

        return $product;
    }

    /**
     * @param  array<string, mixed>  $images
     * @param  array<int, string>  $uploaded  filled with the paths stored here
     * @param  array<int, string>  $obsolete  filled with the paths to delete after commit
     */
    private function saveImages(Product $product, array $images, array &$uploaded, array &$obsolete): void
    {
        foreach ($product->images()->whereKey($images['removed'] ?? [])->get() as $image) {
            $obsolete[] = $image->image;
            $image->delete();
        }

        $kept = $product->images()->get()->keyBy('id');

        foreach ($images['alt_texts'] ?? [] as $id => $altText) {
            $kept->get($id)?->update(['alt_text' => $altText]);
        }

        $sortOrder = (int) $kept->max('sort_order');
        $primary = $images['primary'] ?? null;
        $primaryId = $kept->has($primary) ? (int) $primary : null;

        foreach ($images['new'] ?? [] as $key => $new) {
            $path = $new['file']->store('products', self::DISK)
                ?: throw new RuntimeException('A product image could not be stored.');
            $uploaded[] = $path;

            $image = $product->images()->create([
                'image' => $path,
                'alt_text' => $new['alt_text'],
                'sort_order' => ++$sortOrder,
                'is_primary' => false,
            ]);

            if ($key === $primary) {
                $primaryId = $image->id;
            }
        }

        // Exactly one primary image whenever the product has any: the chosen
        // one, else the current one, else the first.
        $all = $product->images()->get();
        $primaryId ??= ($all->firstWhere('is_primary', true) ?? $all->first())?->id;

        foreach ($all as $image) {
            $image->update(['is_primary' => $image->id === $primaryId]);
        }
    }

    /**
     * @param  array<string, mixed>  $variants
     */
    private function saveVariants(Product $product, array $variants): void
    {
        $product->variants()->whereKey($variants['removed'] ?? [])->delete();

        $rows = $variants['rows'] ?? [];
        $existing = $product->variants()->get()->keyBy('id');

        // When two variants swap SKUs, writing them one by one would hit the
        // unique index, so SKUs that move between variants are parked first.
        $newSkus = array_map(fn (array $row) => mb_strtolower($row['sku']), $rows);

        foreach ($rows as $row) {
            $variant = $row['id'] ? $existing->get($row['id']) : null;

            if ($variant && $variant->sku !== $row['sku'] && in_array(mb_strtolower($variant->sku), $newSkus, true)) {
                $variant->update(['sku' => 'moving-'.Str::uuid()]);
            }
        }

        foreach ($rows as $row) {
            $variant = null;

            if ($row['id']) {
                $variant = $existing->get($row['id'])
                    ?? throw ValidationException::withMessages([
                        'variants' => __('The variant ":name" was deleted by someone else. Reload the page and try again.', ['name' => $row['variant_name']]),
                    ]);
            }

            $values = [
                'variant_name' => $row['variant_name'],
                'sku' => $row['sku'],
                'attributes' => $this->options($variant, $row),
                'price' => $row['price'],
                'sale_price' => $row['sale_price'],
                'status' => $row['status'],
            ];

            $variant ? $variant->update($values) : $product->variants()->create($values);
        }
    }

    /**
     * Size and color for the JSON column, keeping any other attributes the
     * variant already has.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function options(?ProductVariant $variant, array $row): ?array
    {
        $options = [
            ...($variant?->options() ?? []),
            'size' => $row['size'],
            'color' => $row['color'],
        ];

        return array_filter($options, fn ($value) => $value !== null) ?: null;
    }
}
