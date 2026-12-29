<?php

namespace App\Services\ProductImport;

use App\Enums\ImportMode;
use App\Enums\ImportStatus;
use App\Enums\ProductType;
use App\Imports\ProductFileImport;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductImport;
use App\Models\ProductImportRow;
use App\Models\ProductVariant;
use App\Services\ProductSaver;
use App\Support\UniqueSlug;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * The steps of an import. Each method does a small part of the work and
 * says whether there is more; App\Jobs\RunProductImport calls them in turn.
 */
class ProductImporter
{
    public const DISK = 'local';

    private const CHECK_AT_ONCE = 200;

    private const SAVE_AT_ONCE = 20;

    private const PICTURES_AT_ONCE = 20;

    private const NEW_NAMES = ['new_categories', 'new_subcategories', 'new_brands', 'new_tags'];

    public function __construct(
        private ProductFile $file,
        private ProductSaver $saver,
        private CatalogNames $names,
        private ImageFetcher $images,
    ) {}

    /**
     * Step 1: look at the file and start copying its rows. Ends in
     * ProductFileImport, which moves the import on to the next step.
     */
    public function read(ProductImport $import): bool
    {
        if (! Storage::disk(self::DISK)->exists($import->file_path)) {
            throw new InvalidProductFile(__('The uploaded file is gone. Upload it again.'));
        }

        $layout = $this->file->inspect(Storage::disk(self::DISK)->path($import->file_path));
        $import->addToSummary($layout);

        Excel::import(new ProductFileImport($import->id, $layout), $import->file_path, self::DISK, $layout['csv'] ? \Maatwebsite\Excel\Excel::CSV : \Maatwebsite\Excel\Excel::XLSX);

        return false;
    }

    /**
     * Step 2: check the next rows. Products come before what belongs to them.
     */
    public function check(ProductImport $import): bool
    {
        $rows = $import->rows()->where('status', 'pending')->orderBy('id')->limit(self::CHECK_AT_ONCE)->get();

        if ($import->checked_rows === 0) {
            $import->total_rows = $import->rows()->count();

            if ($import->total_rows === 0) {
                throw new InvalidProductFile(__('The file has column names but no products.'));
            }
        }

        // Rows of one sheet at a time: variants look at their product's result.
        $rows = $rows->where('sheet', $rows->first()?->sheet);

        if ($rows->isEmpty()) {
            $import->update(['status' => ImportStatus::Ready]);

            return false;
        }

        $new = Arr::only($import->summary, self::NEW_NAMES);

        $rows->first()->sheet === ProductImportRow::PRODUCTS
            ? $this->checkProducts($import, $rows, $new)
            : $this->checkChildren($import, $rows);

        DB::transaction(function () use ($import, $rows, $new) {
            $rows->each->save();
            $import->checked_rows += $rows->count();
            $import->addToSummary($new);
        });

        return true;
    }

    /**
     * @param  Collection<int, ProductImportRow>  $rows
     * @param  array<string, array<string, string>>  $new  names that do not exist yet
     */
    private function checkProducts(ProductImport $import, Collection $rows, array &$new): void
    {
        $preparer = new RowPreparer($import->clear_blanks);
        $skus = $rows->pluck('sku')->filter()->all();

        $saved = Product::withTrashed()->with('inventory')->withCount('variants')->whereIn('sku', $skus)->get()->keyBy(fn ($p) => mb_strtolower($p->sku));
        $firstRows = $this->firstRows($import, ProductImportRow::PRODUCTS, $skus);
        $variantSkus = ProductVariant::whereIn('sku', $skus)->pluck('sku')->map(mb_strtolower(...))->all();

        $prepared = $rows->map(fn (ProductImportRow $row) => $preparer->product(
            $this->values($import, $row),
            $this->usable($saved->get(mb_strtolower((string) $row->sku))),
        ));

        $slugs = Product::withTrashed()->whereIn('slug', $prepared->map(fn (PreparedRow $p) => $p->data['slug'] ?? null)->filter())->pluck('id', 'slug');
        $wcIds = Product::withTrashed()->whereIn('source_wc_id', $prepared->map(fn (PreparedRow $p) => $p->data['source_wc_id'] ?? null)->filter())->pluck('id', 'source_wc_id');

        foreach ($rows as $i => $row) {
            $result = $prepared[$i];
            $sku = mb_strtolower((string) $row->sku);
            $product = $saved->get($sku);
            $first = $firstRows[$sku] ?? null;

            if ($first && $first->id !== $row->id) {
                $result->errors[] = __('SKU: ":sku" is already in row :row of this file. Give this product its own SKU, or remove the row.', ['sku' => $row->sku, 'row' => $first->row_number]);
            }

            if ($product?->trashed()) {
                $result->errors[] = __('SKU: ":sku" belongs to a deleted product.', ['sku' => $row->sku]);
            }

            if (in_array($sku, $variantSkus, true)) {
                $result->errors[] = __('SKU: ":sku" is already used by a product variant.', ['sku' => $row->sku]);
            }

            if (isset($result->data['slug']) && ($slugs[$result->data['slug']] ?? $product?->id) !== $product?->id) {
                $result->errors[] = __('Slug: ":slug" is already used by another product.', ['slug' => $result->data['slug']]);
            }

            if (isset($result->data['source_wc_id']) && ($wcIds[$result->data['source_wc_id']] ?? $product?->id) !== $product?->id) {
                $result->errors[] = __('WooCommerce ID: :id is already used by another product.', ['id' => $result->data['source_wc_id']]);
            }

            $skip = $row->sku === null ? null : $this->notForThisMode($import, $this->usable($product) !== null);
            $row->product_id = $this->usable($product)?->id;

            // A repeated SKU is always worth reporting, whatever the mode.
            $this->judge($row, $result, $product !== null, $first && $first->id !== $row->id ? null : $skip);

            if ($row->status === 'valid') {
                $missing = $this->missingNames($result->related);

                if ($import->create_missing) {
                    foreach ($missing as $list => $names) {
                        $new[$list] = ($new[$list] ?? []) + $names;
                    }
                } elseif ($missing !== []) {
                    $row->status = 'invalid';
                    $row->errors = array_map(fn (string $name) => __('":name" does not exist in the store.', ['name' => $name]), array_values(array_merge(...array_values($missing))));
                }
            }
        }
    }

    /**
     * Rows of the Variants and Attributes sheets.
     *
     * @param  Collection<int, ProductImportRow>  $rows
     */
    private function checkChildren(ProductImport $import, Collection $rows): void
    {
        $sheet = $rows->first()->sheet;
        $preparer = new RowPreparer($import->clear_blanks);

        $this->resolveWooCommerceParents($import, $rows);

        $skus = $rows->pluck('sku')->filter()->unique()->all();
        $items = $rows->pluck('item')->filter()->all();
        $isVariant = $sheet === ProductImportRow::VARIANTS;

        $products = Product::with('productAttributes')->whereIn('sku', $skus)->get()->keyBy(fn ($p) => mb_strtolower($p->sku));
        $parents = $this->firstRows($import, ProductImportRow::PRODUCTS, $skus, full: true);
        $variants = $isVariant ? ProductVariant::whereIn('sku', $items)->get()->keyBy(fn ($v) => mb_strtolower($v->sku)) : collect();
        $productSkus = $isVariant
            ? [...Product::withTrashed()->whereIn('sku', $items)->pluck('sku')->map(mb_strtolower(...)), ...array_keys($this->firstRows($import, ProductImportRow::PRODUCTS, $items))]
            : [];

        $firstRows = [];

        foreach ($import->rows()->where('sheet', $sheet)->whereIn('item', $items)->orderBy('id')->get(['id', 'row_number', 'sku', 'item']) as $other) {
            $firstRows[$this->itemKey($other, $isVariant)] ??= $other;
        }

        foreach ($rows as $row) {
            $sku = mb_strtolower((string) $row->sku);
            $item = mb_strtolower((string) $row->item);
            $values = $this->values($import, $row);
            $parent = $parents[$sku] ?? null;
            $product = $products->get($sku);
            $variant = $variants->get($item);
            $first = $row->item === null ? null : $firstRows[$this->itemKey($row, $isVariant)] ?? null;

            $result = $isVariant
                ? $preparer->variant($values, $variant?->product_id === $product?->id ? $variant : null, $this->parentPrice($import, $parent, $product))
                : $preparer->attribute($values);

            if ($first && $first->id !== $row->id) {
                $result->errors[] = __('":item" is already in row :row of this sheet.', ['item' => $row->item, 'row' => $first->row_number]);
            }

            if ($row->sku !== null && ! $parent && ! $product) {
                $result->errors[] = __('There is no product with SKU ":sku" in this file or in the store.', ['sku' => $row->sku]);
            } elseif ($parent?->status === 'invalid') {
                $result->errors[] = __('Its product in row :row has errors. Correct that row first.', ['row' => $parent->row_number]);
            } elseif ($isVariant && ($parent || $product) && $this->parentType($import, $parent, $product) !== ProductType::Variable->value) {
                $result->errors[] = __('The product ":sku" is not a variable product, so it cannot have variants.', ['sku' => $row->sku]);
            }

            if ($variant && $variant->product_id !== $product?->id) {
                $result->errors[] = __('SKU: ":sku" is already used by a variant of another product.', ['sku' => $row->item]);
            }

            if (in_array($item, $productSkus, true)) {
                $result->errors[] = __('SKU: ":sku" is already used by a product.', ['sku' => $row->item]);
            }

            $exists = $isVariant
                ? $variant !== null
                : (bool) $product?->productAttributes->contains(fn (ProductAttribute $a) => mb_strtolower($a->attribute_name) === $item);

            // Written the same way everywhere, to find the rows that belong together.
            $row->sku = $parent->sku ?? $product->sku ?? $row->sku;
            $row->product_id = $product?->id;
            $this->judge($row, $result, $exists, $row->sku === null || (! $parent && ! $product) ? null : $this->notForThisMode($import, $product !== null));
        }
    }

    /**
     * In a WooCommerce file a variant names its product by SKU or "id:123".
     *
     * @param  Collection<int, ProductImportRow>  $rows
     */
    private function resolveWooCommerceParents(ProductImport $import, Collection $rows): void
    {
        $ids = $rows->pluck('sku')->filter(fn (?string $sku) => preg_match('/^id:\d+$/i', (string) $sku))
            ->mapWithKeys(fn (string $sku) => [substr($sku, 3) => $sku]);

        if ($ids->isEmpty() || $import->summary['format'] !== 'woocommerce') {
            return;
        }

        $skus = Product::whereIn('source_wc_id', $ids->keys())->pluck('sku', 'source_wc_id')
            ->union($import->rows()->where('sheet', ProductImportRow::PRODUCTS)->whereIn('raw->ID', $ids->keys()->map(strval(...)))
                ->get()->mapWithKeys(fn (ProductImportRow $row) => [$row->raw['ID'] => $row->sku]))
            ->filter();

        foreach ($rows as $row) {
            $row->sku = $skus[preg_replace('/^id:/i', '', (string) $row->sku)] ?? $row->sku;
        }
    }

    private function itemKey(ProductImportRow $row, bool $isVariant): string
    {
        return mb_strtolower($isVariant ? $row->item : "{$row->sku}\n{$row->item}");
    }

    /**
     * Where each SKU is first used in the file.
     *
     * @param  array<int, string>  $skus
     * @return array<string, ProductImportRow>
     */
    private function firstRows(ProductImport $import, string $sheet, array $skus, bool $full = false): array
    {
        $first = [];

        foreach ($import->rows()->where('sheet', $sheet)->whereIn('sku', $skus)->orderBy('id')->get($full ? ['*'] : ['id', 'row_number', 'sku']) as $row) {
            $first[mb_strtolower($row->sku)] ??= $row;
        }

        return $first;
    }

    private function parentType(ProductImport $import, ?ProductImportRow $parent, ?Product $product): string
    {
        $type = $parent ? $this->values($import, $parent)->names('product_type') : [];
        $known = array_intersect(array_map(mb_strtolower(...), $type), array_column(ProductType::cases(), 'value'));

        return reset($known) ?: $product?->product_type->value ?? ProductType::Simple->value;
    }

    private function parentPrice(ProductImport $import, ?ProductImportRow $parent, ?Product $product): ?string
    {
        return ($parent ? $this->values($import, $parent)->decimal('regular_price', 5, PHP_INT_MAX) : null) ?? $product?->regular_price;
    }

    private function usable(?Product $product): ?Product
    {
        return $product?->trashed() ? null : $product;
    }

    private function notForThisMode(ProductImport $import, bool $exists): ?string
    {
        return match (true) {
            $import->mode === ImportMode::Create && $exists => __('Not imported: this SKU is already in the store and you chose "Create new".'),
            $import->mode === ImportMode::Update && ! $exists => __('Not imported: this SKU is not in the store and you chose "Update existing".'),
            default => null,
        };
    }

    private function judge(ProductImportRow $row, PreparedRow $result, bool $exists, ?string $skip): void
    {
        $row->action = $exists ? 'update' : 'create';
        $row->warnings = ($skip ? [$skip] : $result->warnings) ?: null;
        $row->errors = $skip ? null : ($result->errors ?: null);
        $row->status = $skip ? 'skipped' : ($result->errors ? 'invalid' : 'valid');
    }

    private function values(ProductImport $import, ProductImportRow $row): RowValues
    {
        // A WooCommerce variant is a row of the products sheet.
        $sheet = $import->summary['sheets'][$row->sheet] ?? $import->summary['sheets'][ProductImportRow::PRODUCTS];
        $isWoo = $import->summary['format'] === 'woocommerce';

        return new RowValues(
            $row->raw ?? [],
            $isWoo ? $import->summary['sheets'][ProductImportRow::PRODUCTS]['map'] : $sheet['map'],
            $isWoo,
        );
    }

    /**
     * @param  array<string, mixed>  $related
     * @return array<string, array<string, string>> list => lowercase name => name
     */
    private function missingNames(array $related): array
    {
        $missing = [];

        foreach ($related['categories'] ?? [] as [$main, $subcategories]) {
            $id = $this->names->category($main);

            if (! $id) {
                $missing['new_categories'][mb_strtolower($main)] = $main;
            }

            foreach ($subcategories as $name) {
                if (! $id || ! $this->names->subcategory($id, $name)) {
                    $missing['new_subcategories'][mb_strtolower("{$main} > {$name}")] = "{$main} > {$name}";
                }
            }
        }

        foreach (['brands' => $this->names->brand(...), 'tags' => $this->names->tag(...)] as $list => $find) {
            foreach ($related[$list] ?? [] as $name) {
                if (! $find($name)) {
                    $missing["new_{$list}"][mb_strtolower($name)] = $name;
                }
            }
        }

        return $missing;
    }

    /**
     * Step 3: save the next products. All rows of one SKU are saved together
     * or not at all.
     */
    public function save(ProductImport $import): bool
    {
        $created = $updated = $done = 0;

        for ($i = 0; $i < self::SAVE_AT_ONCE; $i++) {
            $lead = $import->rows()->where('status', 'valid')->orderBy('id')->first();

            if (! $lead) {
                $import->update([
                    'status' => ImportStatus::Pictures,
                    'pictures_total' => $import->missingPictures()->count(),
                ]);

                break;
            }

            $rows = $import->rows()->where('status', 'valid')->where('sku', $lead->sku)->orderBy('id')->get();
            $done += $rows->count();

            $isNew = $this->saveProduct($import, $rows);
            $created += (int) ($isNew === true);
            $updated += (int) ($isNew === false);
        }

        $import->incrementEach(['processed_rows' => $done, 'created_products' => $created, 'updated_products' => $updated]);

        return true;
    }

    /**
     * @param  Collection<int, ProductImportRow>  $rows
     * @return bool|null whether the product is new; null when it failed
     */
    private function saveProduct(ProductImport $import, Collection $rows): ?bool
    {
        $sku = $rows->first()->sku;

        try {
            $product = Product::with(['inventory', 'images', 'productAttributes', 'variants'])->withCount('variants')->where('sku', $sku)->first();

            // The store may have changed since the rows were checked.
            if ($reason = $this->notForThisMode($import, $product !== null)) {
                throw new RowsNotSaved([$reason]);
            }

            [$data, $related] = $this->collect($import, $rows, $product);

            $saved = $this->saver->save($product, $data, $related, fn (Product $saved) => $import->rows()
                ->whereKey($rows->modelKeys())->update(['status' => 'imported', 'product_id' => $saved->id]));

            return $saved->wasRecentlyCreated;
        } catch (Throwable $e) {
            $errors = match (true) {
                $e instanceof RowsNotSaved => $e->errors,
                $e instanceof ValidationException => Arr::flatten($e->errors()),
                $e instanceof UniqueConstraintViolationException => [__('The SKU, slug or WooCommerce ID is already used by another product.')],
                default => [__('This product could not be saved because of a system error. Nothing of it was changed.')],
            };

            if (! $e instanceof RowsNotSaved && ! $e instanceof ValidationException && ! $e instanceof UniqueConstraintViolationException) {
                report($e);
            }

            $rows->each->update(['status' => 'failed', 'errors' => $errors]);

            return null;
        }
    }

    /**
     * Turn the rows of one product into what ProductSaver needs.
     *
     * @param  Collection<int, ProductImportRow>  $rows
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function collect(ProductImport $import, Collection $rows, ?Product $product): array
    {
        $preparer = new RowPreparer($import->clear_blanks);
        $data = $related = $variants = $attributes = $errors = [];

        foreach ($rows as $row) {
            $values = $this->values($import, $row);

            if ($row->sheet === ProductImportRow::PRODUCTS) {
                $result = $preparer->product($values, $product);
                $data = $result->data;
                $related = $result->related;
                array_push($attributes, ...$related['attributes'] ?? []);
            } elseif ($row->sheet === ProductImportRow::VARIANTS) {
                $variant = $product?->variants->first(fn (ProductVariant $v) => mb_strtolower((string) $v->sku) === mb_strtolower((string) $row->item));
                $result = $preparer->variant($values, $variant, $data['regular_price'] ?? $product?->regular_price);
                $variants[] = ['id' => $variant?->id] + $result->data;
            } else {
                $result = $preparer->attribute($values);
                $attributes[] = $result->data;
            }

            array_push($errors, ...$result->errors);
        }

        if ($errors !== []) {
            throw new RowsNotSaved($errors);
        }

        if (! $product) {
            $data['slug'] ??= UniqueSlug::make(Product::withTrashed(), $data['name']) ?: 'product-'.Str::lower(Str::random(8));
        }

        unset($related['attributes']);

        if (isset($related['categories'])) {
            [$related['categories'], $related['subcategories']] = $this->categoryIds($import, $related['categories']);
        }

        foreach (['brands' => $this->names->brand(...), 'tags' => $this->names->tag(...)] as $list => $find) {
            if (isset($related[$list])) {
                $related[$list] = array_map(fn (string $name) => ['id' => $find($name), 'name' => $name], $related[$list]);
            }
        }

        if (isset($related['images'])) {
            $related['images'] = $this->imageChanges($related['images'], $product);
        }

        if ($variants !== []) {
            $related['variants'] = ['rows' => $variants];
        }

        if ($attributes !== []) {
            $related['attributes'] = $this->attributeChanges($attributes, $product);
        }

        return [$data, $related];
    }

    /**
     * @param  array<int, array{0: string, 1: array<int, string>}>  $categories
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private function categoryIds(ProductImport $import, array $categories): array
    {
        $ids = $subcategoryIds = [];
        $gone = fn (string $name) => throw new RowsNotSaved([__('The category ":name" does not exist in the store.', ['name' => $name])]);

        foreach ($categories as [$main, $subcategories]) {
            $ids[] = $id = $this->names->category($main, $import->create_missing) ?? $gone($main);

            foreach ($subcategories as $name) {
                $subcategoryIds[] = $this->names->subcategory($id, $name, $import->create_missing) ?? $gone($name);
            }
        }

        return [$ids, $subcategoryIds];
    }

    /**
     * Keep the images that are in the list, add the new ones and remove the
     * others.
     *
     * @param  array{links: array<int, string>, alt_texts: array<int, string>|null, main: int|null}  $images
     * @return array<string, mixed>
     */
    private function imageChanges(array $images, ?Product $product): array
    {
        $saved = $product?->images->keyBy('id') ?? new Collection;
        $order = $new = $altTexts = [];

        foreach ($images['links'] as $i => $link) {
            $match = $saved->first(fn ($image) => ! in_array($image->id, $order, true) && ($image->original_url === $link
                || $image->image_path === $link
                || ($image->image_path !== null && str_ends_with($link, 'storage/'.$image->image_path))));

            $key = $match?->id ?? "new{$i}";
            $order[] = $key;

            if (! $match) {
                $new[$key] = $link;
            }

            if ($images['alt_texts'] !== null) {
                $altTexts[$key] = ($images['alt_texts'][$i] ?? '') ?: null;
            }
        }

        return [
            'new' => $new,
            'alt_texts' => $altTexts,
            'removed' => $saved->keys()->diff($order)->all(),
            'order' => $order,
            'primary' => $order[($images['main'] ?? 1) - 1] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $attributes
     * @return array{rows: array<int, array<string, mixed>>, removed: array<int, int>}
     */
    private function attributeChanges(array $attributes, ?Product $product): array
    {
        $saved = $product?->productAttributes->keyBy(fn (ProductAttribute $a) => mb_strtolower($a->attribute_name)) ?? collect();
        $position = (int) $saved->max('sort_order');
        $rows = $removed = [];

        foreach ($attributes as $attribute) {
            $key = mb_strtolower($attribute['name']);
            $current = $saved->get($key);

            if ($attribute['remove'] ?? false) {
                if ($current) {
                    $removed[] = $current->id;
                }

                continue;
            }

            // The same attribute on both sheets: the Attributes sheet, read last, wins.
            $rows[$key] = array_replace($rows[$key] ?? [
                'id' => $current?->id,
                'attribute_name' => $current->attribute_name ?? $attribute['name'],
                'sort_order' => $current->sort_order ?? ++$position,
                ...($current ? [] : [
                    'attribute_values' => null,
                    'is_visible' => true,
                    'is_global' => in_array($attribute['name'], ProductAttribute::STANDARD, true),
                ]),
            ], Arr::only($attribute, ['is_visible', 'is_global']), array_key_exists('values', $attribute) ? ['attribute_values' => $attribute['values'] ?: null] : []);
        }

        return ['rows' => array_values($rows), 'removed' => array_diff($removed, array_column($rows, 'id'))];
    }

    /**
     * Step 4: get the files of the images that are only links so far.
     */
    public function fetchPictures(ProductImport $import): bool
    {
        $summary = $import->summary;
        $images = $import->missingPictures()->where('id', '>', $summary['picture_cursor'] ?? 0)->orderBy('id')->limit(self::PICTURES_AT_ONCE)->get();

        if ($images->isEmpty()) {
            $import->update(['status' => ImportStatus::Completed, 'finished_at' => now()]);

            return false;
        }

        $reasons = $summary['picture_errors'] ?? [];
        $failed = 0;

        foreach ($images as $image) {
            if ($reason = $this->images->fetch($image)) {
                $failed++;
                $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
            }
        }

        $import->incrementEach(['pictures_done' => $images->count() - $failed, 'pictures_failed' => $failed]);
        $import->addToSummary(['picture_cursor' => $images->last()->id, 'picture_errors' => array_slice($reasons, 0, 20)]);

        return true;
    }
}
