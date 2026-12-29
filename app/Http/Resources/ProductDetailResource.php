<?php

namespace App\Http\Resources;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductMultiimage;
use App\Models\ProductVariant;
use Illuminate\Http\Request;

/**
 * Everything the product page shows.
 *
 * @mixin Product
 */
class ProductDetailResource extends ProductResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $size = fn (?string $value) => $value === null || (float) $value === 0.0 ? null : (float) $value;

        return [
            ...parent::toArray($request),
            'gtin' => $this->gtin,
            'mpn' => $this->mpn,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'weight_kg' => $size($this->weight),
            'length_cm' => $size($this->length),
            'width_cm' => $size($this->width),
            'height_cm' => $size($this->height),
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'images' => $this->pictures()->map(fn (ProductMultiimage $image) => ['url' => $image->url(), 'alt' => $image->alt_text]),
            'subcategories' => $this->subcategories
                ->filter(fn ($sub) => $sub->status && $sub->category?->status)
                ->map(fn ($sub) => ['name' => $sub->name, 'slug' => $sub->slug, 'category' => ['name' => $sub->category->name, 'slug' => $sub->category->slug]])->values(),
            'brands' => $this->brands->map(fn ($brand) => ['name' => $brand->name, 'slug' => $brand->slug]),
            'tags' => $this->tags->pluck('name'),
            'attributes' => $this->productAttributes
                ->filter(fn (ProductAttribute $a) => $a->is_visible && $a->attribute_values)
                ->map(fn (ProductAttribute $a) => ['name' => $a->attribute_name, 'values' => $a->attribute_values])->values(),
            'variants' => $this->activeVariants()->map(fn (ProductVariant $v) => $this->variant($v)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function variant(ProductVariant $variant): array
    {
        // A variant without a stock record of its own shares the product's.
        $stock = $this->inventories->firstWhere('product_variant_id', $variant->id) ?? $this->inventory;
        $prices = $this->variantPrices($variant);
        $availability = Inventory::availabilityOf($stock);

        return [
            'id' => $variant->id,
            'name' => $variant->variant_name,
            'sku' => $variant->sku,
            'options' => (object) $variant->options(),
            ...$prices,
            'availability' => $availability,
            'max_quantity' => $stock?->maxQuantity(),
            'can_add_to_cart' => $prices['price'] !== null && $availability !== 'out_of_stock',
        ];
    }
}
