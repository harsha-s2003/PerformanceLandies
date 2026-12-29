<?php

namespace App\Livewire\Admin\Products;

use App\Enums\ProductType;
use App\Enums\StockStatus;
use App\Livewire\Admin\Products\Concerns\ManagesProductAttributes;
use App\Livewire\Admin\Products\Concerns\ManagesProductCategories;
use App\Livewire\Admin\Products\Concerns\ManagesProductImages;
use App\Livewire\Admin\Products\Concerns\ManagesProductTerms;
use App\Livewire\Admin\Products\Concerns\ManagesProductVariants;
use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\Inventory;
use App\Models\Product;
use App\Services\ProductSaver;
use App\Support\Money;
use App\Support\UniqueSlug;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The one form for creating and editing a product with everything that
 * belongs to it. Each section with rows of its own lives in a trait under
 * Concerns. Nothing is written until save(); removing something here only
 * marks it.
 */
#[Layout('layouts.admin')]
class ProductForm extends Component
{
    use AuthorizesCatalog,
        ManagesProductAttributes,
        ManagesProductCategories,
        ManagesProductImages,
        ManagesProductTerms,
        ManagesProductVariants;

    public const TAX_STATUSES = ['taxable' => 'Taxable', 'shipping' => 'Shipping only', 'none' => 'None'];

    public const VISIBILITIES = [
        'visible' => 'Shop and search', 'catalog' => 'Shop only', 'search' => 'Search only', 'hidden' => 'Hidden',
    ];

    private const MONEY_RULES = ['numeric', 'decimal:0,5', 'min:0', 'max:999999999.99999'];

    private const TEXT_FIELDS = [
        'name', 'slug', 'sku', 'gtin', 'mpn', 'short_description', 'description', 'tax_class', 'shipping_class',
        'commodity_code', 'country_of_origin', 'customs_description', 'meta_title', 'meta_description', 'meta_keywords',
    ];

    private const PRICE_FIELDS = ['regular_price', 'sale_price', 'cost_price'];

    private const DATE_FIELDS = ['sale_price_starts_at', 'sale_price_ends_at'];

    private const SIZE_FIELDS = ['weight', 'length', 'width', 'height'];

    /** Fields copied to the products table without conversion. */
    private const PLAIN_FIELDS = [
        'product_type', 'published', 'is_featured', 'is_virtual', 'status', 'catalog_visibility',
        'tax_status', 'allow_customer_reviews',
    ];

    #[Locked]
    public ?Product $product = null;

    // A. Basic information
    public string $name = '';

    public string $slug = '';

    #[Locked]
    public bool $slugEdited = false;

    public string $sku = '';

    public string $gtin = '';

    public string $mpn = '';

    public string $product_type = 'simple';

    public bool $published = true;

    public bool $status = true;

    public bool $is_featured = false;

    public bool $is_virtual = false;

    public bool $allow_customer_reviews = true;

    public string $catalog_visibility = 'visible';

    // C. Description
    public string $short_description = '';

    public string $description = '';

    // D. Pricing and tax
    public string $regular_price = '';

    public string $sale_price = '';

    public string $sale_price_starts_at = '';

    public string $sale_price_ends_at = '';

    public string $cost_price = '';

    public string $tax_status = 'taxable';

    public string $tax_class = '';

    // G. Inventory and shipping
    public bool $manage_stock = false;

    public string $stock_quantity = '';

    public string $stock_status = 'in_stock';

    public string $low_stock_threshold = '';

    public bool $backorders_allowed = false;

    public bool $sold_individually = false;

    public string $weight = '';

    public string $length = '';

    public string $width = '';

    public string $height = '';

    public string $shipping_class = '';

    public string $commodity_code = '';

    public string $country_of_origin = '';

    public string $customs_description = '';

    // H. SEO
    public string $meta_title = '';

    public string $meta_description = '';

    public string $meta_keywords = '';

    public function mount(?Product $product = null): void
    {
        $this->product = $product?->exists ? $product : null;
        $this->loadSpecs($this->product);

        if (! $this->product) {
            return;
        }

        $this->slugEdited = true;

        foreach (self::TEXT_FIELDS as $field) {
            $this->{$field} = (string) $product->{$field};
        }

        foreach (self::PRICE_FIELDS as $field) {
            $this->{$field} = Money::input($product->{$field});
        }

        foreach (self::DATE_FIELDS as $field) {
            $this->{$field} = (string) $product->{$field}?->format('Y-m-d\TH:i');
        }

        foreach (self::SIZE_FIELDS as $field) {
            $this->{$field} = $product->{$field} === null ? '' : rtrim(rtrim($product->{$field}, '0'), '.');
        }

        foreach (array_diff(self::PLAIN_FIELDS, ['product_type']) as $field) {
            $this->{$field} = $product->{$field};
        }

        $this->product_type = $product->product_type->value;

        $this->loadInventory($product->inventory ?? new Inventory);
        $this->loadCategories($product);
        $this->loadImages($product);
        $this->loadVariants($product);
        $this->loadTerms($product);
    }

    private function loadInventory(Inventory $inventory): void
    {
        $this->manage_stock = $inventory->manage_stock;
        $this->stock_quantity = (string) $inventory->stock_quantity;
        $this->stock_status = $inventory->stock_status->value;
        $this->low_stock_threshold = (string) $inventory->low_stock_threshold;
        $this->backorders_allowed = $inventory->backorders_allowed;
        $this->sold_individually = $inventory->sold_individually;
    }

    public function updatedName(): void
    {
        if (! $this->slugEdited) {
            $this->slug = $this->generatedSlug();
        }
    }

    public function updatedSlug(): void
    {
        $this->slug = Str::slug($this->slug);
        $this->slugEdited = $this->slug !== '';
        $this->updatedName();
    }

    public function isVariable(): bool
    {
        return $this->product_type === ProductType::Variable->value;
    }

    /**
     * Simple and variable, plus an imported product's own type.
     *
     * @return array<int, ProductType>
     */
    public function productTypes(): array
    {
        $types = [ProductType::Simple, ProductType::Variable];
        $current = $this->product?->getOriginal('product_type');

        return $current && ! in_array($current, $types, true) ? [...$types, $current] : $types;
    }

    /**
     * Values already used on other products, offered while typing.
     *
     * @return array<string, array<int, string>>
     */
    #[Computed]
    public function knownClasses(): array
    {
        return array_map(
            fn (string $column) => Product::whereNotNull($column)->distinct()->orderBy($column)->limit(50)->pluck($column)->all(),
            ['tax_class' => 'tax_class', 'shipping_class' => 'shipping_class'],
        );
    }

    public function save(ProductSaver $saver): void
    {
        $this->sku = trim($this->sku);
        $this->tidyVariants();

        if ($this->slug === '') {
            $this->slug = $this->generatedSlug();
        }

        $this->validate();
        $creating = $this->product === null;

        try {
            $product = $saver->save($this->product, $this->productData(), [
                'categories' => array_map(intval(...), $this->categoryIds),
                'subcategories' => array_map(intval(...), $this->subcategoryIds),
                'images' => $this->imageData(),
                'attributes' => $this->specData(),
                'inventory' => $this->inventoryData(),
                'variants' => $this->variantData(),
                'brands' => $this->brands,
                'tags' => $this->tags,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Someone else took a slug or SKU after validation passed.
            // Validating again points at the exact field.
            $this->validate();

            throw ValidationException::withMessages([
                'sku' => __('A slug, SKU, brand or tag was just added by someone else. Please save again.'),
            ]);
        }

        session()->flash('catalog-status', $creating
            ? __('Product ":name" created.', ['name' => $product->name])
            : __('Product ":name" updated.', ['name' => $product->name]));

        $this->redirectRoute('admin.products.index');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $size = ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:99999999.9999'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('products', 'slug')->ignore($this->product?->id),
            ],
            'sku' => [
                'nullable', 'string', 'max:100',
                Rule::unique('products', 'sku')->ignore($this->product?->id),
                $this->notAnotherProductsVariantSku(),
            ],
            'gtin' => ['nullable', 'string', 'max:100'],
            'mpn' => ['nullable', 'string', 'max:100'],
            'product_type' => ['required', Rule::in(array_column($this->productTypes(), 'value')), $this->noSavedVariantsLeft()],
            'published' => ['boolean'],
            'status' => ['boolean'],
            'is_featured' => ['boolean'],
            'is_virtual' => ['boolean'],
            'allow_customer_reviews' => ['boolean'],
            'catalog_visibility' => ['required', Rule::in(array_keys(self::VISIBILITIES))],

            'short_description' => ['nullable', 'string', 'max:10000'],
            'description' => ['nullable', 'string', 'max:200000'],

            'regular_price' => [
                Rule::requiredIf($this->published && $this->product_type === ProductType::Simple->value),
                'nullable', ...self::MONEY_RULES,
            ],
            'sale_price' => ['nullable', ...self::MONEY_RULES, $this->notAboveRegularPrice()],
            'sale_price_starts_at' => ['nullable', 'date'],
            'sale_price_ends_at' => ['nullable', 'date', ...($this->sale_price_starts_at !== '' ? ['after:sale_price_starts_at'] : [])],
            'cost_price' => ['nullable', ...self::MONEY_RULES],
            'tax_status' => ['required', Rule::in(array_keys(self::TAX_STATUSES))],
            'tax_class' => ['nullable', 'string', 'max:100'],

            'manage_stock' => ['boolean'],
            'stock_quantity' => [Rule::requiredIf($this->manage_stock), 'nullable', 'integer', 'min:0', 'max:2000000000'],
            'stock_status' => ['required', Rule::enum(StockStatus::class)],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'backorders_allowed' => ['boolean'],
            'sold_individually' => ['boolean'],
            'weight' => $size,
            'length' => $size,
            'width' => $size,
            'height' => $size,
            'shipping_class' => ['nullable', 'string', 'max:100'],
            'commodity_code' => ['nullable', 'string', 'max:100'],
            'country_of_origin' => ['nullable', 'string', 'max:100'],
            'customs_description' => ['nullable', 'string', 'max:2000'],

            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:1000'],
            'meta_keywords' => ['nullable', 'string', 'max:1000'],

            ...$this->categoryRules(),
            ...$this->imageRules(),
            ...$this->specRules(),
            ...$this->variantRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'slug.unique' => __('This slug is already used, possibly by a deleted product. Choose another one.'),
            'slug.regex' => __('Use only lowercase letters, numbers and single dashes.'),
            'sku.unique' => __('This SKU is already used, possibly by a deleted product.'),
            'regular_price.required' => __('A published product needs a price. Add one, or turn off Published.'),
            'sale_price_ends_at.after' => __('The sale must end after it starts.'),
            'categoryIds.*.exists' => __('A selected category does not exist any more.'),
            'specs.*.name.distinct' => __('This attribute is listed twice.'),
            'variants.required' => __('A variable product needs at least one variant.'),
            'variants.*.sku.unique' => __('This SKU is already used by another product\'s variant.'),
            'variants.*.sku.distinct' => __('This SKU is used twice in this form.'),
            'variants.*.regular_price.required' => __('Enter a price here or on the product.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'sku' => 'SKU',
            'gtin' => 'GTIN',
            'mpn' => 'MPN',
            'sale_price_starts_at' => __('sale start date'),
            'sale_price_ends_at' => __('sale end date'),
            'low_stock_threshold' => __('low stock amount'),
            'newImages.*' => __('image'),
            'altTexts.*' => __('alt text'),
            'specs.*.name' => __('attribute name'),
            'specs.*.values' => __('attribute values'),
            'specs.*.values.*' => __('attribute value'),
            'variants.*.variant_name' => __('variant name'),
            'variants.*.sku' => __('variant SKU'),
            'variants.*.size' => __('size'),
            'variants.*.color' => __('color'),
            'variants.*.other.*.name' => __('attribute name'),
            'variants.*.other.*.value' => __('attribute value'),
            'variants.*.regular_price' => __('regular price'),
            'variants.*.sale_price' => __('sale price'),
            'variants.*.status' => __('status'),
        ];
    }

    private function noSavedVariantsLeft(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! $this->isVariable() && $this->variantIds !== []) {
                $fail(__('This product still has saved variants. Choose Variable, remove them, then change the type.'));
            }
        };
    }

    private function notAboveRegularPrice(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if ($this->regular_price === '') {
                $fail(__('Enter a regular price before setting a sale price.'));
            } elseif (is_numeric($value) && is_numeric($this->regular_price) && (float) $value > (float) $this->regular_price) {
                $fail(__('The sale price cannot be higher than the regular price.'));
            }
        };
    }

    private function generatedSlug(): string
    {
        return UniqueSlug::make(Product::withTrashed(), $this->name, $this->product?->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function productData(): array
    {
        $values = $this->only(self::PLAIN_FIELDS);

        foreach ([...self::TEXT_FIELDS, ...self::PRICE_FIELDS, ...self::DATE_FIELDS, ...self::SIZE_FIELDS] as $field) {
            $values[$field] = $this->nullIfBlank($this->{$field});
        }

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private function inventoryData(): array
    {
        return [
            'manage_stock' => $this->manage_stock,
            'stock_quantity' => $this->nullIfBlank($this->stock_quantity),
            'stock_status' => $this->stock_status,
            'low_stock_threshold' => $this->nullIfBlank($this->low_stock_threshold),
            'backorders_allowed' => $this->backorders_allowed,
            'sold_individually' => $this->sold_individually,
        ];
    }

    private function nullIfBlank(mixed $value): mixed
    {
        return is_string($value) && trim($value) === '' ? null : $value;
    }

    public function render(): View
    {
        return view('livewire.admin.products.product-form')
            ->title($this->product ? __('Edit product') : __('New product'));
    }
}
