<?php

namespace App\Http\Resources;

use App\Enums\ProductType;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductMultiimage;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * What a product card shows. Lists only what customers may know: never add
 * cost_price here.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $variants = $this->activeVariants();
        $prices = $this->cardPrices($variants);
        $availability = Inventory::availabilityOf($this->inventory);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'sku' => $this->sku,
            'type' => $this->product_type->value,
            'is_featured' => $this->is_featured,
            ...$prices,
            'price_varies' => $variants->map(fn (ProductVariant $v) => $this->variantPrices($v)['price'])->unique()->count() > 1,
            'availability' => $availability,
            'max_quantity' => $this->inventory?->maxQuantity(),
            // Can go straight into the cart, without choosing a variant first.
            'can_add_to_cart' => $this->product_type === ProductType::Simple && $prices['price'] !== null && $availability !== 'out_of_stock',
            'image' => $this->pictures()->first()?->url(),
            'categories' => $this->categories->where('status', true)->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->values(),
        ];
    }

    /**
     * Pictures whose file is here, the main one first.
     *
     * @return Collection<int, ProductMultiimage>
     */
    protected function pictures(): Collection
    {
        return $this->images->whereNotNull('image_path')->sortByDesc('is_primary')->values();
    }

    /**
     * @return Collection<int, ProductVariant>
     */
    protected function activeVariants(): Collection
    {
        return $this->product_type === ProductType::Variable ? $this->variants->where('status', true)->values() : collect();
    }

    /**
     * @param  Collection<int, ProductVariant>  $variants
     * @return array{price: ?float, regular_price: ?float, sale_price: ?float, on_sale: bool}
     */
    private function cardPrices(Collection $variants): array
    {
        return $variants->map(fn (ProductVariant $v) => $this->variantPrices($v))->whereNotNull('price')->sortBy('price')->first()
            ?? $this->prices($this->regular_price, $this->isOnSale() ? $this->sale_price : null);
    }

    /**
     * A variant without a price of its own costs what the product costs.
     *
     * @return array{price: ?float, regular_price: ?float, sale_price: ?float, on_sale: bool}
     */
    protected function variantPrices(ProductVariant $variant): array
    {
        return $variant->regular_price === null && $variant->sale_price === null
            ? $this->prices($this->regular_price, $this->isOnSale() ? $this->sale_price : null)
            : $this->prices($variant->regular_price ?? $this->regular_price, $variant->sale_price);
    }

    /**
     * @return array{price: ?float, regular_price: ?float, sale_price: ?float, on_sale: bool}
     */
    private function prices(?string $regular, ?string $sale): array
    {
        $round = fn (?string $amount) => $amount === null ? null : round((float) $amount, 2);

        return ['price' => $round($sale ?? $regular), 'regular_price' => $round($regular), 'sale_price' => $round($sale), 'on_sale' => $sale !== null];
    }
}
