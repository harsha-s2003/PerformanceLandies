<?php

namespace App\Services\ProductImport;

use App\Enums\ProductType;
use App\Enums\StockStatus;
use App\Livewire\Admin\Products\ProductForm;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Str;

/**
 * Applies the same rules as the product form to a row of a file.
 *
 * A column that is not in the file is never touched. A blank cell keeps the
 * current value, or empties it when $clearBlanks is on.
 */
class RowPreparer
{
    private const MAX_PRICE = 999999999.99999;

    private const MAX_SIZE = 99999999.9999;

    /** Text columns and their longest value. */
    private const TEXTS = [
        'gtin' => 100, 'mpn' => 100, 'tax_class' => 100, 'shipping_class' => 100, 'commodity_code' => 100,
        'country_of_origin' => 100, 'customs_description' => 2000, 'purchase_note' => 10000, 'external_url' => 2000,
        'button_text' => 255, 'meta_title' => 255, 'meta_description' => 1000, 'meta_keywords' => 1000,
    ];

    private const YES_NO = ['is_featured', 'status', 'is_virtual', 'is_downloadable', 'allow_customer_reviews'];

    public function __construct(private bool $clearBlanks = false) {}

    /**
     * @param  Product|null  $product  the saved product with this SKU, with its inventory
     */
    public function product(RowValues $row, ?Product $product): PreparedRow
    {
        $data = ['sku' => $row->text('sku', 100)];

        if ($data['sku'] === null) {
            $row->error('sku', __('is empty. Every product needs an SKU to be imported.'));
        }

        $name = $row->text('name', 255);

        if ($name !== null) {
            $data['name'] = $name;
        } elseif (! $product) {
            $row->error('name', __('is empty. A new product needs a name.'));
        }

        if ($row->filled('slug')) {
            $data['slug'] = $row->text('slug', 255);

            if ($data['slug'] !== Str::slug($data['slug'])) {
                $row->error('slug', __('use only lowercase letters, numbers and single dashes.'));
            }
        }

        foreach (self::TEXTS as $field => $max) {
            $this->put($data, $row, $field, $row->text($field, $max));
        }

        $this->put($data, $row, 'short_description', $row->longText('short_description', 10000));
        $this->put($data, $row, 'description', $row->longText('description', 200000));

        foreach (['regular_price', 'sale_price', 'cost_price'] as $field) {
            $this->put($data, $row, $field, $row->decimal($field, 5, self::MAX_PRICE));
        }

        foreach (['weight', 'length', 'width', 'height'] as $field) {
            $this->put($data, $row, $field, $row->decimal($field, 4, self::MAX_SIZE));
        }

        $this->put($data, $row, 'sale_price_starts_at', $row->date('sale_price_starts_at'));
        $this->put($data, $row, 'sale_price_ends_at', $row->date('sale_price_ends_at', endOfDay: true));
        $this->put($data, $row, 'download_limit', $this->unlimited($row, 'download_limit'));
        $this->put($data, $row, 'download_expiry_days', $this->unlimited($row, 'download_expiry_days'));
        $this->put($data, $row, 'source_wc_id', $row->integer('source_wc_id', PHP_INT_MAX));
        $this->put($data, $row, 'parent_source_wc_id', $this->parentId($row));

        foreach (['grouped_products', 'upsells', 'cross_sells'] as $field) {
            $this->put($data, $row, $field, $row->names($field) ?: null);
        }

        // These columns always have a value, so a blank cell never empties them.
        $data += array_filter([
            'published' => $this->published($row),
            'tax_status' => $row->choice('tax_status', array_keys(ProductForm::TAX_STATUSES)),
            'catalog_visibility' => $row->choice('catalog_visibility', array_keys(ProductForm::VISIBILITIES)),
            'position' => $row->integer('position', negative: true),
            ...array_combine(self::YES_NO, array_map($row->yesNo(...), self::YES_NO)),
            ...$this->productType($row),
        ], fn ($value) => $value !== null);

        $this->checkPrices($row, $data, $product);
        $this->checkType($row, $data, $product);

        return new PreparedRow($data, array_filter([
            'categories' => $this->list($row, 'categories', $this->categories($row)),
            'brands' => $this->list($row, 'brands', $this->names($row, 'brands')),
            'tags' => $this->list($row, 'tags', $this->names($row, 'tags')),
            'images' => $this->images($row),
            'attributes' => $this->attributes($row),
            'inventory' => $this->inventory($row, $product?->inventory),
        ], fn ($value) => $value !== null), $row->errors, $row->warnings);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function put(array &$data, RowValues $row, string $field, mixed $value): void
    {
        if ($value !== null || ($this->clearBlanks && $row->has($field) && ! $row->filled($field))) {
            $data[$field] = $value;
        }
    }

    /**
     * Null means "leave the current ones alone".
     *
     * @param  array<int|string, mixed>  $items
     * @return array<int|string, mixed>|null
     */
    private function list(RowValues $row, string $field, array $items): ?array
    {
        return $row->filled($field) || ($this->clearBlanks && $row->has($field)) ? $items : null;
    }

    private function published(RowValues $row): ?bool
    {
        // WooCommerce: 1 published, 0 private, -1 draft.
        return $row->get('published') === '-1' ? false : $row->yesNo('published');
    }

    /**
     * WooCommerce writes -1 for "no limit".
     */
    private function unlimited(RowValues $row, string $field): ?int
    {
        return $row->get($field) === '-1' ? null : $row->integer($field);
    }

    private function parentId(RowValues $row): ?int
    {
        $parent = preg_replace('/^id:/i', '', $row->get('parent_source_wc_id'));

        if ($parent !== '' && ! ctype_digit($parent)) {
            $row->warn('parent_source_wc_id', __('":value" is not a WooCommerce ID, so it is not saved.', ['value' => $parent]));

            return null;
        }

        return $parent === '' ? null : (int) $parent;
    }

    /**
     * WooCommerce adds "virtual" and "downloadable" to the type.
     *
     * @return array<string, mixed>
     */
    private function productType(RowValues $row): array
    {
        $words = array_map(mb_strtolower(...), $row->names('product_type'));
        $values = [];

        foreach ($words as $word) {
            if (in_array($word, ['virtual', 'downloadable'], true)) {
                $values["is_{$word}"] = true;
            } elseif ($type = ProductType::tryFrom($word)) {
                $values['product_type'] = $type->value;
            } else {
                $row->error('product_type', __('":value" is not allowed. Use :allowed.', [
                    'value' => $word, 'allowed' => implode(', ', array_column(ProductType::cases(), 'value')),
                ]));
            }
        }

        // The type cell is the only place WooCommerce says so.
        return $row->wooCommerce && $words !== [] ? $values + ['is_virtual' => false, 'is_downloadable' => false] : $values;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function checkPrices(RowValues $row, array $data, ?Product $product): void
    {
        $value = fn (string $field) => array_key_exists($field, $data) ? $data[$field] : $product?->{$field};

        $regular = $value('regular_price');
        $sale = $value('sale_price');
        $type = $data['product_type'] ?? $product?->product_type->value ?? ProductType::Simple->value;
        $published = $data['published'] ?? $product->published ?? true;

        if ($regular === null && $published && $type === ProductType::Simple->value && ! $row->filled('regular_price')) {
            $row->error('regular_price', __('is empty. A published product needs a price.'));
        }

        if ($sale !== null && $regular === null) {
            $row->error('sale_price', __('needs a regular price as well.'));
        } elseif ($sale !== null && (float) $sale > (float) $regular) {
            $row->error('sale_price', __('the sale price (:sale) is higher than the regular price (:regular).', ['sale' => (float) $sale, 'regular' => (float) $regular]));
        }

        $starts = $value('sale_price_starts_at');
        $ends = $value('sale_price_ends_at');

        if ($starts && $ends && strtotime((string) $ends) <= strtotime((string) $starts)) {
            $row->error('sale_price_ends_at', __('the sale must end after it starts.'));
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function checkType(RowValues $row, array $data, ?Product $product): void
    {
        if ($product && isset($data['product_type'])
            && $data['product_type'] !== ProductType::Variable->value && $product->variants_count > 0) {
            $row->error('product_type', __('this product still has saved variants, so it must stay variable.'));
        }
    }

    /**
     * @return array<int, array{0: string, 1: array<int, string>}> main category and what is under it
     */
    private function categories(RowValues $row): array
    {
        $paths = $row->names('categories');

        // WooCommerce exported some as "HEIGHT KITS; LANDROVER": two categories.
        if ($row->wooCommerce) {
            $paths = array_merge(...array_map(fn (string $path) => explode(';', $path), $paths ?: ['']));
        }

        $categories = [];

        foreach ($paths as $path) {
            $names = array_values(array_filter(array_map(trim(...), explode('>', $path)), fn ($name) => $name !== ''));

            foreach ($names as $name) {
                if (mb_strlen($name) > 255) {
                    $row->error('categories', __('a name is too long.'));
                }
            }

            if (count($names) > 2) {
                $row->warn('categories', __('":path" has more than 2 levels, so all lower levels are saved directly under :main.', ['path' => $path, 'main' => $names[0]]));
            }

            if ($names !== []) {
                $main = mb_strtolower($names[0]);
                $categories[$main] ??= [$names[0], []];

                foreach (array_slice($names, 1) as $name) {
                    $categories[$main][1][mb_strtolower($name)] ??= $name;
                }
            }
        }

        return array_map(fn (array $category) => [$category[0], array_values($category[1])], array_values($categories));
    }

    /**
     * @return array<int, string>
     */
    private function names(RowValues $row, string $field): array
    {
        $names = $row->names($field);

        foreach ($names as $name) {
            if (mb_strlen($name) > 255) {
                $row->error($field, __('a name is too long.'));
            }
        }

        return $names;
    }

    /**
     * @return array{links: array<int, string>, alt_texts: array<int, string>|null, main: int|null}|null
     */
    private function images(RowValues $row): ?array
    {
        $links = $this->list($row, 'images', $row->links('images'));

        if ($links === null) {
            return null;
        }

        if (count($links) > ProductForm::MAX_IMAGES) {
            $row->error('images', __('a product can have up to :max images, this one has :count.', ['max' => ProductForm::MAX_IMAGES, 'count' => count($links)]));
        }

        foreach ($links as $link) {
            if ($problem = ImageFetcher::problemWith($link)) {
                $row->error('images', $problem);
            }
        }

        // Not values(): an empty one in between still counts.
        $altTexts = $row->filled('image_alt_texts') ? array_map(
            fn (string $text) => trim(str_replace('\|', '|', $text)),
            preg_split(RowValues::BAR, $row->get('image_alt_texts')),
        ) : null;

        if (array_filter($altTexts ?? [], fn (string $text) => mb_strlen($text) > 255) !== []) {
            $row->error('image_alt_texts', __('a text is longer than 255 letters.'));
        }

        $main = $row->integer('main_image');

        if ($main !== null && ($main < 1 || $main > count($links))) {
            $row->error('main_image', __('there is no picture number :number.', ['number' => $main]));
        }

        return ['links' => $links, 'alt_texts' => $altTexts, 'main' => $main];
    }

    /**
     * Attributes in the product row. `values` null keeps the attribute but
     * without values; an attribute to delete has `remove`.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function attributes(RowValues $row): ?array
    {
        $attributes = [];

        foreach ($row->fields('attr:') as $field) {
            if ($row->filled($field) || $this->clearBlanks) {
                $values = $this->attributeValues($row, $field);
                $attributes[] = ['name' => substr($field, 5), 'values' => $values, 'remove' => $values === []];
            }
        }

        foreach (preg_grep('/:name$/', $row->fields('woo:')) as $field) {
            $prefix = substr($field, 0, -4);
            $name = $row->text($field, 100);

            if ($name !== null) {
                $attributes[] = array_filter([
                    'name' => $name,
                    'values' => $this->attributeValues($row, $prefix.'value'),
                    'is_visible' => $row->yesNo($prefix.'visible'),
                    'is_global' => $row->yesNo($prefix.'global'),
                ], fn ($value) => $value !== null);
            }
        }

        return $attributes ?: null;
    }

    /**
     * @return array<int, string>
     */
    private function attributeValues(RowValues $row, string $field): array
    {
        $values = $row->values($field);

        if (count($values) > 200) {
            $row->error($field, __('has more than 200 values.'));
        }

        foreach ($values as $value) {
            if (mb_strlen($value) > 255) {
                $row->error($field, __('a value is longer than 255 letters.'));
            }
        }

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private function inventory(RowValues $row, ?Inventory $current): array
    {
        $values = array_filter([
            'backorders_allowed' => $this->backorders($row),
            'sold_individually' => $row->yesNo('sold_individually'),
            'manage_stock' => $row->yesNo('manage_stock'),
        ], fn ($value) => $value !== null);

        $this->put($values, $row, 'low_stock_threshold', $row->integer('low_stock_threshold'));

        $quantity = $row->integer('stock_quantity');

        if ($quantity !== null) {
            $values['stock_quantity'] = $quantity;
            $values += ['manage_stock' => true];
        } elseif ($row->wooCommerce && $row->has('stock_quantity') && ! $row->filled('stock_quantity')) {
            $values['manage_stock'] = false;
        } elseif (($values['manage_stock'] ?? false) && $current?->stock_quantity === null) {
            $row->error('manage_stock', __('is Yes, so Stock Quantity must be filled in.'));
        }

        $status = str_replace([' ', '_', '-'], '', mb_strtolower($row->get('stock_status')));

        match (true) {
            $status === '' => null,
            in_array($status, ['instock', '1', 'yes', 'true'], true) => $values['stock_status'] = StockStatus::InStock->value,
            in_array($status, ['outofstock', '0', 'no', 'false'], true) => $values['stock_status'] = StockStatus::OutOfStock->value,
            in_array($status, ['backorder', 'onbackorder'], true) => $values = ['stock_status' => StockStatus::InStock->value, 'backorders_allowed' => true] + $values,
            default => $row->error('stock_status', __('":value" is not allowed. Use :allowed.', ['value' => $row->get('stock_status'), 'allowed' => 'In stock, Out of stock, Backorder'])),
        };

        return $values;
    }

    private function backorders(RowValues $row): ?bool
    {
        // WooCommerce: allowed, but tell the customer.
        return mb_strtolower($row->get('backorders_allowed')) === 'notify' ? true : $row->yesNo('backorders_allowed');
    }

    /**
     * @param  ProductVariant|null  $variant  the saved variant with this SKU
     * @param  string|null  $productPrice  used when the variant has no price of its own
     */
    public function variant(RowValues $row, ?ProductVariant $variant, ?string $productPrice): PreparedRow
    {
        // In a WooCommerce file the variant is an ordinary product row.
        $woo = $row->wooCommerce && ! $row->has('variant_sku');
        $sku = $woo ? 'sku' : 'variant_sku';
        $data = ['sku' => $row->text($sku, 100)];

        if ($data['sku'] === null) {
            $row->error($sku, __('is empty. Every variant needs its own SKU.'));
        }

        if ($row->get($woo ? 'parent_source_wc_id' : 'sku') === '') {
            $row->error($woo ? 'parent_source_wc_id' : 'sku', __('is empty. Fill in the SKU of the product this belongs to.'));
        }

        $options = $woo ? $this->wooOptions($row) : $this->options($row, $variant);
        $name = $row->text($woo ? 'name' : 'variant_name', 255);

        if ($name !== null) {
            $data['variant_name'] = $name;
        } elseif (! $variant) {
            $row->error($woo ? 'name' : 'variant_name', __('is empty. A new variant needs a name.'));
        }

        if ($options !== null) {
            $data['attributes'] = $options ?: null;
        }

        $this->put($data, $row, 'regular_price', $row->decimal('regular_price', 5, self::MAX_PRICE));
        $this->put($data, $row, 'sale_price', $row->decimal('sale_price', 5, self::MAX_PRICE));

        $status = $woo ? $this->published($row) : $row->yesNo('status');

        if ($status !== null) {
            $data['status'] = $status;
        }

        $value = fn (string $field) => array_key_exists($field, $data) ? $data[$field] : $variant?->{$field};
        $regular = $value('regular_price') ?? $productPrice;
        $sale = $value('sale_price');

        if ($regular === null && ! $row->filled('regular_price')) {
            $row->error('regular_price', __('is empty. Enter a price here or on the product.'));
        }

        if ($sale !== null && $regular !== null && (float) $sale > (float) $regular) {
            $row->error('sale_price', __('the sale price (:sale) is higher than the regular price (:regular).', ['sale' => (float) $sale, 'regular' => (float) $regular]));
        }

        return new PreparedRow($data, [], $row->errors, $row->warnings);
    }

    /**
     * Size, color and the rest; the parts not in the file stay as they are.
     *
     * @return array<string, string>|null
     */
    private function options(RowValues $row, ?ProductVariant $variant): ?array
    {
        $saved = $variant?->options() ?? [];
        $sizeAndColor = ['size' => 1, 'color' => 1];
        $options = array_intersect_key($saved, $sizeAndColor);
        $other = array_diff_key($saved, $sizeAndColor);

        foreach (['size', 'color'] as $field) {
            $value = $row->text($field, 100);

            if ($value !== null) {
                $options[$field] = $value;
            } elseif ($this->clearBlanks && $row->has($field)) {
                unset($options[$field]);
            }
        }

        if ($row->filled('other') || ($this->clearBlanks && $row->has('other'))) {
            $other = [];

            foreach ($row->values('other') as $pair) {
                [$name, $value] = array_map(trim(...), explode(':', $pair, 2) + [1 => '']);

                if ($name === '' || $value === '' || mb_strlen($name) > 100 || mb_strlen($value) > 255) {
                    $row->error('other', __('":value" is not written as Name: Value.', ['value' => mb_strimwidth($pair, 0, 60, '…')]));
                } elseif (in_array(mb_strtolower($name), ['size', 'color', ...array_map(mb_strtolower(...), array_keys($other))], true)) {
                    $row->error('other', __('":name" is there twice. Size and Color have their own columns.', ['name' => $name]));
                } else {
                    $other[$name] = $value;
                }
            }
        }

        return $options + $other;
    }

    /**
     * @return array<string, string>|null
     */
    private function wooOptions(RowValues $row): ?array
    {
        $options = [];

        foreach (preg_grep('/:name$/', $row->fields('woo:')) as $field) {
            $name = $row->text($field, 100);
            $value = $row->text(substr($field, 0, -4).'value', 255);

            if ($name !== null && $value !== null) {
                $lower = mb_strtolower($name);
                $options[in_array($lower, ['size', 'color'], true) ? $lower : $name] = $value;
            }
        }

        return $options ?: null;
    }

    /**
     * A row of the Attributes sheet.
     */
    public function attribute(RowValues $row): PreparedRow
    {
        if (! $row->filled('sku')) {
            $row->error('sku', __('is empty. Fill in the SKU of the product this belongs to.'));
        }

        $name = $row->text('attribute_name', 100);

        if ($name === null) {
            $row->error('attribute_name', __('is empty.'));
        }

        $data = array_filter([
            'name' => $name,
            'values' => $this->list($row, 'values', $this->attributeValues($row, 'values')),
            'is_visible' => $row->yesNo('is_visible'),
            'is_global' => $row->yesNo('is_global'),
        ], fn ($value) => $value !== null);

        return new PreparedRow($data, [], $row->errors, $row->warnings);
    }
}
