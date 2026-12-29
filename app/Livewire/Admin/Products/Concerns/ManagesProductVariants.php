<?php

namespace App\Livewire\Admin\Products\Concerns;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

/**
 * Purchasable size/color variants, used only while the type is Variable.
 */
trait ManagesProductVariants
{
    /** @var array<string, array<string, mixed>> Rows of the variant table, by row key. */
    public array $variants = [];

    /** @var array<string, int> Row key => id, for variants that are already saved. */
    #[Locked]
    public array $variantIds = [];

    /** @var array<int, int> Saved variant ids to delete on save. */
    #[Locked]
    public array $removedVariants = [];

    protected function loadVariants(Product $product): void
    {
        foreach ($product->variants()->orderBy('id')->get() as $variant) {
            $key = "saved{$variant->id}";
            $options = array_map(fn ($value) => is_array($value) ? implode(', ', $value) : (string) $value, $variant->options());
            $other = [];

            foreach (array_diff_key($options, ['size' => 1, 'color' => 1]) as $name => $value) {
                $other[$this->newRowKey()] = ['name' => (string) $name, 'value' => $value];
            }

            $this->variantIds[$key] = $variant->id;
            $this->variants[$key] = [
                'variant_name' => $variant->variant_name,
                'sku' => (string) $variant->sku,
                'size' => $options['size'] ?? '',
                'color' => $options['color'] ?? '',
                'other' => $other,
                'regular_price' => Money::input($variant->regular_price),
                'sale_price' => Money::input($variant->sale_price),
                'status' => $variant->status,
            ];
        }
    }

    public function updatedProductType(): void
    {
        $this->resetValidation(['variants', 'product_type']);

        if ($this->isVariable() && $this->variants === []) {
            $this->addVariant();
        }
    }

    public function addVariant(): void
    {
        $this->variants[$this->newRowKey()] = [
            'variant_name' => '',
            'sku' => '',
            'size' => '',
            'color' => '',
            'other' => [],
            'regular_price' => '',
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
        $this->resetValidation();
    }

    public function addVariantOption(string $key): void
    {
        if (isset($this->variants[$key])) {
            $this->variants[$key]['other'][$this->newRowKey()] = ['name' => '', 'value' => ''];
        }
    }

    public function removeVariantOption(string $key, string $option): void
    {
        unset($this->variants[$key]['other'][$option]);
    }

    private function newRowKey(): string
    {
        return 'new'.Str::lower(Str::random(10));
    }

    /**
     * Trim SKUs and drop "other" rows nobody filled in.
     */
    private function tidyVariants(): void
    {
        foreach ($this->variants as $key => $row) {
            $this->variants[$key]['sku'] = trim((string) ($row['sku'] ?? ''));
            $this->variants[$key]['other'] = array_filter(
                $row['other'] ?? [],
                fn (array $option) => trim(($option['name'] ?? '').($option['value'] ?? '')) !== '',
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function variantRules(): array
    {
        if (! $this->isVariable()) {
            return [];
        }

        return [
            'variants' => ['required', 'array', 'max:100'],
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
            'variants.*.other' => ['array', 'max:20', $this->distinctOptionNames()],
            'variants.*.other.*.name' => ['required', 'string', 'max:100'],
            'variants.*.other.*.value' => ['required', 'string', 'max:255'],
            'variants.*.regular_price' => [
                Rule::requiredIf($this->regular_price === ''), 'nullable', ...self::MONEY_RULES,
            ],
            'variants.*.sale_price' => ['nullable', ...self::MONEY_RULES, $this->notAboveVariantPrice()],
            'variants.*.status' => ['boolean'],
        ];
    }

    private function distinctOptionNames(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $names = array_map(fn ($option) => mb_strtolower(trim((string) ($option['name'] ?? ''))), (array) $value);
            $names = [...array_values($names), 'size', 'color'];

            if (count($names) !== count(array_unique($names))) {
                $fail(__('Each attribute name can be used once per variant. Size and color have their own fields.'));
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

    private function notAboveVariantPrice(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $price = $this->variants[explode('.', $attribute)[1]]['regular_price'] ?? '';
            $price = $price === '' ? $this->regular_price : $price;

            if (is_numeric($value) && is_numeric($price) && (float) $value > (float) $price) {
                $fail(__('The sale price cannot be higher than the regular price.'));
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function variantData(): array
    {
        $rows = [];

        foreach ($this->isVariable() ? $this->variants : [] as $key => $row) {
            $options = array_filter(
                ['size' => $this->nullIfBlank($row['size'] ?? null), 'color' => $this->nullIfBlank($row['color'] ?? null)],
                fn ($value) => $value !== null,
            );

            foreach ($row['other'] ?? [] as $option) {
                $options[trim($option['name'])] = trim($option['value']);
            }

            $rows[] = [
                'id' => $this->variantIds[$key] ?? null,
                'variant_name' => $row['variant_name'],
                'sku' => $row['sku'],
                'attributes' => $options ?: null,
                'regular_price' => $this->nullIfBlank($row['regular_price'] ?? null),
                'sale_price' => $this->nullIfBlank($row['sale_price'] ?? null),
                'status' => (bool) ($row['status'] ?? true),
            ];
        }

        return ['rows' => $rows, 'removed' => $this->removedVariants];
    }
}
