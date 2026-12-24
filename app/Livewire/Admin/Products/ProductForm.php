<?php

namespace App\Livewire\Admin\Products;

use App\Enums\ProductType;
use App\Livewire\Concerns\AuthorizesCatalog;
use App\Models\Category;
use App\Models\CategorySubcategory;
use App\Models\Product;
use App\Models\ProductMultiimage;
use App\Models\ProductVariant;
use App\Services\ProductSaver;
use App\Support\UniqueSlug;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The one form for creating and editing a product, its images and variants.
 * Nothing is written until save(); removing an image or variant here only
 * marks it.
 */
#[Layout('layouts.admin')]
class ProductForm extends Component
{
    use AuthorizesCatalog, WithFileUploads;

    public const MAX_IMAGES = 12;

    private const IMAGE_RULES = ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'];

    /** Optional text/number columns: an empty input is stored as NULL. */
    private const NULLABLE = [
        'category_id', 'subcategory_id', 'short_description', 'description',
        'sale_price', 'cost_price', 'weight', 'length', 'width', 'height',
        'meta_title', 'meta_description', 'meta_keywords',
    ];

    #[Locked]
    public ?Product $product = null;

    // A. Basic details
    public string $name = '';

    public string $slug = '';

    #[Locked]
    public bool $slugEdited = false;

    public string $sku = '';

    public string $product_type = 'simple';

    public bool $status = true;

    public bool $is_featured = false;

    // B. Category
    public string $category_id = '';

    public string $subcategory_id = '';

    // C. Description
    public string $short_description = '';

    public string $description = '';

    // D. Pricing
    public string $regular_price = '';

    public string $sale_price = '';

    public string $cost_price = '';

    // E. Specifications
    public string $weight = '';

    public string $length = '';

    public string $width = '';

    public string $height = '';

    // F. Images. The two inputs below hand their files over to $newImages.

    /** @var TemporaryUploadedFile|null */
    public $mainUpload = null;

    /** @var array<int, TemporaryUploadedFile> */
    public $galleryUploads = [];

    /** @var array<string, TemporaryUploadedFile> Files waiting to be saved, by key. */
    #[Locked]
    public array $newImages = [];

    /** Key of the file chosen with the "main image" input, if still unsaved. */
    #[Locked]
    public ?string $mainKey = null;

    /** @var array<int, int> Saved image ids to delete on save. */
    #[Locked]
    public array $removedImages = [];

    /** @var array<int|string, string> Alt text, by saved image id or new image key. */
    public array $altTexts = [];

    /** Saved image id or new image key. */
    #[Locked]
    public string $primaryImage = '';

    // G. Variants

    /** @var array<string, array<string, mixed>> Rows of the variant table, by row key. */
    public array $variants = [];

    /** @var array<string, int> Row key => id, for variants that are already saved. */
    #[Locked]
    public array $variantIds = [];

    /** @var array<int, int> Saved variant ids to delete on save. */
    #[Locked]
    public array $removedVariants = [];

    // H. SEO
    public string $meta_title = '';

    public string $meta_description = '';

    public string $meta_keywords = '';

    public function mount(?Product $product = null): void
    {
        if (! $product?->exists) {
            $this->product = null;

            return;
        }

        $this->product = $product;
        $this->slugEdited = true;
        $this->product_type = $product->product_type->value;
        $this->status = $product->status;
        $this->is_featured = $product->is_featured;

        foreach (['name', 'slug', 'sku', 'regular_price', ...self::NULLABLE] as $field) {
            $this->{$field} = (string) $product->{$field};
        }

        foreach ($product->images as $image) {
            $this->altTexts[$image->id] = (string) $image->alt_text;

            if ($image->is_primary) {
                $this->primaryImage = (string) $image->id;
            }
        }

        foreach ($product->variants()->orderBy('id')->get() as $variant) {
            $key = "saved{$variant->id}";
            $this->variantIds[$key] = $variant->id;
            $this->variants[$key] = [
                'variant_name' => $variant->variant_name,
                'sku' => $variant->sku,
                'size' => (string) ($variant->options()['size'] ?? ''),
                'color' => (string) ($variant->options()['color'] ?? ''),
                'price' => (string) $variant->price,
                'sale_price' => (string) $variant->sale_price,
                'status' => $variant->status,
            ];
        }
    }

    // ---- Basic details and category ------------------------------------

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

    public function updatedCategoryId(): void
    {
        $this->subcategory_id = '';
        $this->resetValidation(['category_id', 'subcategory_id']);
    }

    public function updatedProductType(): void
    {
        $this->resetValidation('variants');

        if ($this->product_type === ProductType::Variable->value) {
            if ($this->variants === []) {
                $this->addVariant();
            }

            return;
        }

        // Back to simple: drop rows nobody has filled in yet.
        foreach ($this->variants as $key => $row) {
            if (! isset($this->variantIds[$key]) && implode('', array_diff_key($row, ['status' => 1])) === '') {
                unset($this->variants[$key]);
            }
        }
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
     * Only the subcategories of the chosen category.
     *
     * @return Collection<int, CategorySubcategory>
     */
    #[Computed]
    public function subcategories(): Collection
    {
        return CategorySubcategory::where('category_id', (int) $this->category_id)
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'status']);
    }

    // ---- Images --------------------------------------------------------

    /**
     * Saved images that are not marked for removal.
     *
     * @return Collection<int, ProductMultiimage>
     */
    #[Computed]
    public function savedImages(): Collection
    {
        return $this->product
            ? $this->product->images()->whereKeyNot($this->removedImages)->get()
            : new Collection;
    }

    public function updatedMainUpload(): void
    {
        $file = $this->mainUpload;
        $this->mainUpload = null;
        $this->resetValidation('mainUpload');

        if (! $file) {
            return;
        }

        // Choosing another main image replaces the previous unsaved choice.
        $replaces = $this->mainKey;
        $key = $this->stageImage($file, 'mainUpload', $replaces ? 1 : 0);

        if ($key) {
            if ($replaces) {
                $this->removeNewImage($replaces);
            }

            $this->mainKey = $key;
            $this->primaryImage = $key;
        }
    }

    public function updatedGalleryUploads(): void
    {
        $files = $this->galleryUploads;
        $this->galleryUploads = [];
        $this->resetValidation('galleryUploads');

        foreach ($files as $file) {
            $this->stageImage($file, 'galleryUploads');
        }

        $this->ensurePrimaryImage();
    }

    public function makePrimary(string $key): void
    {
        if (isset($this->newImages[$key]) || $this->savedImages->contains('id', (int) $key)) {
            $this->primaryImage = $key;
        }
    }

    public function removeNewImage(string $key): void
    {
        unset($this->newImages[$key], $this->altTexts[$key]);

        if ($this->mainKey === $key) {
            $this->mainKey = null;
        }

        $this->ensurePrimaryImage();
    }

    public function removeSavedImage(int $id): void
    {
        if ($this->savedImages->contains('id', $id)) {
            $this->removedImages[] = $id;
            unset($this->savedImages, $this->altTexts[$id]);
        }

        $this->ensurePrimaryImage();
    }

    /**
     * Check one uploaded file and add it to the images waiting to be saved.
     * A bad file is reported and skipped; the good ones are kept.
     */
    private function stageImage(TemporaryUploadedFile $file, string $field, int $freeing = 0): ?string
    {
        $name = $file->getClientOriginalName();

        if ($this->savedImages->count() + count($this->newImages) - $freeing >= self::MAX_IMAGES) {
            $this->addError($field, __(':name was not added: a product can have up to :max images.', [
                'name' => $name, 'max' => self::MAX_IMAGES,
            ]));

            return null;
        }

        $validator = Validator::make(['file' => $file], ['file' => self::IMAGE_RULES], [], ['file' => $name]);

        if ($validator->fails()) {
            $this->addError($field, $validator->errors()->first());

            return null;
        }

        $key = 'new'.Str::lower(Str::random(10));
        $this->newImages[$key] = $file;
        $this->altTexts[$key] = '';

        return $key;
    }

    private function ensurePrimaryImage(): void
    {
        $keys = [...$this->savedImages->modelKeys(), ...array_keys($this->newImages)];

        if (! in_array($this->primaryImage, array_map(strval(...), $keys), true)) {
            $this->primaryImage = (string) ($keys[0] ?? '');
        }
    }

    // ---- Variants ------------------------------------------------------

    public function addVariant(): void
    {
        $this->variants['new'.Str::lower(Str::random(10))] = [
            'variant_name' => '',
            'sku' => '',
            'size' => '',
            'color' => '',
            'price' => '',
            'sale_price' => '',
            'status' => true,
        ];

        $this->resetValidation('variants');
    }

    public function removeVariant(string $key): void
    {
        if (isset($this->variantIds[$key])) {
            $this->removedVariants[] = $this->variantIds[$key];
        }

        unset($this->variants[$key], $this->variantIds[$key]);
        $this->resetValidation('variants');
    }

    // ---- Saving --------------------------------------------------------

    public function save(ProductSaver $saver): void
    {
        $this->sku = trim($this->sku);

        foreach ($this->variants as $key => $row) {
            $this->variants[$key]['sku'] = trim((string) ($row['sku'] ?? ''));
        }

        if ($this->slug === '') {
            $this->slug = $this->generatedSlug();
        }

        $data = $this->validate();
        $creating = $this->product === null;

        try {
            $product = $saver->save(
                $this->product,
                $this->productData($data),
                $this->imageData($data),
                $this->variantData($data),
            );
        } catch (UniqueConstraintViolationException) {
            // Someone else took a slug or SKU after validation passed.
            // Validating again points at the exact field.
            $this->validate();

            throw ValidationException::withMessages([
                'sku' => __('A slug or SKU was just used by another product. Please check and save again.'),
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
        $money = ['numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'];
        $size = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('products', 'slug')->ignore($this->product?->id),
            ],
            'sku' => [
                'required', 'string', 'max:100',
                Rule::unique('products', 'sku')->ignore($this->product?->id),
                $this->notAnotherProductsVariantSku(),
            ],
            'product_type' => ['required', Rule::enum(ProductType::class)],
            'status' => ['boolean'],
            'is_featured' => ['boolean'],

            'category_id' => [
                'nullable', 'required_without:subcategory_id', 'integer',
                Rule::exists('category', 'id')->whereNull('deleted_at'),
            ],
            'subcategory_id' => ['nullable', 'integer', $this->subcategoryOfChosenCategory()],

            'short_description' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:100000'],

            'regular_price' => ['required', ...$money],
            'sale_price' => ['nullable', ...$money, 'lte:regular_price'],
            'cost_price' => ['nullable', ...$money],

            'weight' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999.999'],
            'length' => $size,
            'width' => $size,
            'height' => $size,

            'newImages' => ['array'],
            'newImages.*' => self::IMAGE_RULES,
            'altTexts' => ['array'],
            'altTexts.*' => ['nullable', 'string', 'max:255'],

            'variants' => [
                'array', 'max:100',
                Rule::requiredIf($this->product_type === ProductType::Variable->value),
                Rule::prohibitedIf($this->product_type === ProductType::Simple->value),
            ],
            'variants.*.variant_name' => ['required', 'string', 'max:255'],
            'variants.*.sku' => [
                'required', 'string', 'max:100', 'distinct:ignore_case',
                // This product's own variants are compared by `distinct`, so
                // two of them can swap SKUs in one save.
                Rule::unique('product_variants', 'sku')->where(
                    fn ($query) => $query->when($this->product, fn ($q) => $q->where('product_id', '!=', $this->product->id))
                ),
                $this->notAProductSku(),
            ],
            'variants.*.size' => ['nullable', 'string', 'max:100'],
            'variants.*.color' => ['nullable', 'string', 'max:100'],
            'variants.*.price' => ['nullable', ...$money],
            'variants.*.sale_price' => ['nullable', ...$money, $this->notAboveVariantPrice()],
            'variants.*.status' => ['boolean'],

            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:1000'],
            'meta_keywords' => ['nullable', 'string', 'max:1000'],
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
            'category_id.required_without' => __('Choose a category.'),
            'sale_price.lte' => __('The sale price cannot be higher than the regular price.'),
            'variants.required' => __('A variable product needs at least one variant.'),
            'variants.prohibited' => __('A simple product cannot have variants. Remove them, or choose Variable as the product type.'),
            'variants.*.sku.unique' => __('This SKU is already used by another product\'s variant.'),
            'variants.*.sku.distinct' => __('This SKU is used twice in this form.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'sku' => 'SKU',
            'category_id' => __('category'),
            'subcategory_id' => __('subcategory'),
            'newImages.*' => __('image'),
            'altTexts.*' => __('alt text'),
            'variants.*.variant_name' => __('variant name'),
            'variants.*.sku' => __('variant SKU'),
            'variants.*.size' => __('size'),
            'variants.*.color' => __('color'),
            'variants.*.price' => __('price'),
            'variants.*.sale_price' => __('sale price'),
            'variants.*.status' => __('status'),
        ];
    }

    private function subcategoryOfChosenCategory(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $subcategory = CategorySubcategory::find($value);

            if (! $subcategory) {
                $fail(__('The selected subcategory does not exist.'));
            } elseif ($this->category_id !== '' && $subcategory->category_id !== (int) $this->category_id) {
                $fail(__('The selected subcategory does not belong to the selected category.'));
            }
        };
    }

    private function notAnotherProductsVariantSku(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $taken = ProductVariant::where('sku', $value)
                ->when($this->product, fn ($q) => $q->where('product_id', '!=', $this->product->id))
                ->exists();

            if ($taken) {
                $fail(__('This SKU is already used by a product variant.'));
            }
        };
    }

    private function notAProductSku(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (mb_strtolower((string) $value) === mb_strtolower($this->sku)) {
                $fail(__('This SKU is the same as the product SKU.'));

                return;
            }

            $taken = Product::withTrashed()->where('sku', $value)
                ->when($this->product, fn ($q) => $q->whereKeyNot($this->product->id))
                ->exists();

            if ($taken) {
                $fail(__('This SKU is already used by another product.'));
            }
        };
    }

    private function notAboveVariantPrice(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $price = $this->variants[explode('.', $attribute)[1]]['price'] ?? '';
            $price = $price === '' ? $this->regular_price : $price;

            if (is_numeric($value) && is_numeric($price) && (float) $value > (float) $price) {
                $fail(__('The sale price cannot be higher than the price.'));
            }
        };
    }

    private function generatedSlug(): string
    {
        return UniqueSlug::make(Product::withTrashed(), $this->name, $this->product?->id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function productData(array $data): array
    {
        $values = array_diff_key($data, array_flip(['newImages', 'altTexts', 'variants']));

        foreach (self::NULLABLE as $field) {
            $values[$field] = $this->nullIfBlank($values[$field] ?? null);
        }

        // A subcategory always implies its category.
        if ($values['subcategory_id'] && ! $values['category_id']) {
            $values['category_id'] = CategorySubcategory::findOrFail($values['subcategory_id'])->category_id;
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function imageData(array $data): array
    {
        $altTexts = array_map($this->nullIfBlank(...), $data['altTexts'] ?? []);

        return [
            'new' => array_map(
                fn (string $key) => ['file' => $this->newImages[$key], 'alt_text' => $altTexts[$key] ?? null],
                array_combine(array_keys($this->newImages), array_keys($this->newImages)),
            ),
            'alt_texts' => array_filter($altTexts, is_int(...), ARRAY_FILTER_USE_KEY),
            'removed' => $this->removedImages,
            'primary' => $this->primaryImage,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function variantData(array $data): array
    {
        $rows = [];

        foreach ($data['variants'] ?? [] as $key => $row) {
            $rows[] = [
                'id' => $this->variantIds[$key] ?? null,
                'variant_name' => $row['variant_name'],
                'sku' => $row['sku'],
                'size' => $this->nullIfBlank($row['size'] ?? null),
                'color' => $this->nullIfBlank($row['color'] ?? null),
                'price' => $this->nullIfBlank($row['price'] ?? null),
                'sale_price' => $this->nullIfBlank($row['sale_price'] ?? null),
                'status' => (bool) ($row['status'] ?? true),
            ];
        }

        return ['rows' => $rows, 'removed' => $this->removedVariants];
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
