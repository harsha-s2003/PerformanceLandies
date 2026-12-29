<?php

namespace App\Services;

use App\Http\Requests\Api\ProductListRequest;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductAttribute;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The product queries behind the public API.
 */
class Storefront
{
    /** What a product card needs; the detail page loads more. */
    public const CARD = ['images', 'inventory', 'variants', 'categories'];

    /**
     * @return Builder<Product>
     */
    public function products(ProductListRequest $request): Builder
    {
        $query = $this->shelf($request);

        if ($availability = $request->values('availability')) {
            $query->where(function (Builder $q) use ($availability) {
                foreach ($availability as $state) {
                    $q->orWhere(fn (Builder $q) => $this->whereAvailability($q, $state));
                }
            });
        }

        if ($brands = $request->values('brand')) {
            $query->whereHas('brands', fn (Builder $q) => $q->whereIn('slug', $brands));
        }

        if ($models = $request->values('model')) {
            $query->whereHas('productAttributes', fn (Builder $q) => $q
                ->where('attribute_name', 'MODEL')
                ->where('is_visible', true)
                ->where(function (Builder $q) use ($models) {
                    foreach ($models as $model) {
                        $q->orWhereJsonContains('attribute_values', $model);
                    }
                }));
        }

        [$price, $bindings] = $this->price();

        // Customers see and choose rounded prices.
        foreach (['min_price' => '>=', 'max_price' => '<='] as $name => $operator) {
            if ($request->validated($name) !== null) {
                $query->whereRaw("round({$price}, 2) {$operator} ? + 0", [...$bindings, $request->validated($name)]);
            }
        }

        match ($request->validated('sort') ?? 'default') {
            'latest' => $query->latest('products.created_at')->orderByDesc('products.id'),
            'price_asc' => $query->orderByRaw("{$price} is null", $bindings)->orderByRaw("{$price} asc", $bindings),
            'price_desc' => $query->orderByRaw("{$price} desc", $bindings),
            'name' => $query->orderBy('products.name'),
            'default' => $query->orderBy('products.position')->orderBy('products.name'),
        };

        return $query->orderBy('products.id');
    }

    /**
     * What there is to filter by in this category or search, whatever else is
     * ticked, so the choices do not disappear while someone uses them.
     *
     * @return array<string, mixed>
     */
    public function filters(ProductListRequest $request): array
    {
        $shelf = fn () => $this->shelf($request);
        $ids = $shelf()->select('products.id');
        [$price, $bindings] = $this->price();
        $range = $shelf()->toBase()->selectRaw("min({$price}) as low, max({$price}) as high", [...$bindings, ...$bindings])->first();

        return [
            'price' => [
                'min' => $range->low === null ? null : round((float) $range->low, 2),
                'max' => $range->high === null ? null : round((float) $range->high, 2),
            ],
            'availability' => array_map(fn (string $state) => [
                'value' => $state,
                'count' => $shelf()->where(fn (Builder $q) => $this->whereAvailability($q, $state))->count(),
            ], ProductListRequest::AVAILABILITY),
            'brands' => Brand::query()
                ->withCount(['products' => fn (Builder $q) => $q->whereIn('products.id', $ids)])
                ->whereHas('products', fn (Builder $q) => $q->whereIn('products.id', $ids))
                ->orderBy('name')->get()
                ->map(fn (Brand $brand) => ['name' => $brand->name, 'slug' => $brand->slug, 'count' => $brand->products_count])->all(),
            'models' => ProductAttribute::query()
                ->where('attribute_name', 'MODEL')->where('is_visible', true)->whereIn('product_id', $ids)
                ->pluck('attribute_values')->flatten()->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
        ];
    }

    /**
     * Linked products first (upsells, then cross-sells), filled up with others
     * from the same subcategory and category.
     *
     * @return Collection<int, Product>
     */
    public function related(Product $product, int $limit = 4): Collection
    {
        $related = new Collection;
        $add = function (Builder $query) use (&$related, $product, $limit) {
            if ($related->count() < $limit) {
                $related = $related->concat($query->listed()->with(self::CARD)
                    ->whereKeyNot([$product->id, ...$related->modelKeys()])
                    ->orderBy('products.position')->orderByDesc('products.id')
                    ->limit($limit - $related->count())->get());
            }
        };

        if ($linked = array_merge($product->upsells ?? [], $product->cross_sells ?? [])) {
            $add(Product::query()->whereIn('sku', $linked));
        }

        foreach (['subcategories', 'categories'] as $relation) {
            if ($product->{$relation}->isNotEmpty()) {
                $add(Product::query()->whereHas($relation, fn (Builder $q) => $q->whereKey($product->{$relation}->modelKeys())));
            }
        }

        return $related;
    }

    /**
     * The products of a category, search or collection, before other filters.
     *
     * @return Builder<Product>
     */
    private function shelf(ProductListRequest $request): Builder
    {
        $search = trim($request->validated('search') ?? '');
        $query = Product::query()->listed($search !== '');

        if ($search !== '') {
            $query->search($search);
        }

        $categories = $request->values('category');

        if ($categories) {
            $query->whereHas('categories', fn (Builder $q) => $q->where('status', true)->whereIn('slug', $categories));
        }

        if ($subcategories = $request->values('subcategory')) {
            $query->whereHas('subcategories', fn (Builder $q) => $q
                ->where('status', true)
                ->whereIn('slug', $subcategories)
                ->whereHas('category', fn (Builder $q) => $q
                    ->where('status', true)
                    ->when($categories, fn (Builder $q) => $q->whereIn('slug', $categories))));
        }

        if ($request->boolean('featured')) {
            $query->where('products.is_featured', true);
        }

        if ($request->boolean('on_sale')) {
            $query->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $this->whereOnSale($q))
                ->orWhereHas('variants', fn (Builder $q) => $q->where('status', true)->whereNotNull('sale_price')));
        }

        return $query;
    }

    /**
     * SQL for what a product costs now: "from" its cheapest variant, if any.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function price(): array
    {
        $now = now()->toDateTimeString();
        $own = 'case when products.sale_price is not null'
            .' and (products.sale_price_starts_at is null or products.sale_price_starts_at <= ?)'
            .' and (products.sale_price_ends_at is null or products.sale_price_ends_at > ?)'
            .' then products.sale_price else products.regular_price end';
        $variants = DB::getTablePrefix().'product_variants';

        return [
            "coalesce((select min(coalesce(v.sale_price, v.regular_price, {$own})) from {$variants} v where v.product_id = products.id and v.status = 1), {$own})",
            [$now, $now, $now, $now],
        ];
    }

    /**
     * @param  Builder<Product>  $query
     */
    private function whereOnSale(Builder $query): void
    {
        $query->whereNotNull('products.sale_price')
            ->where(fn (Builder $q) => $q->whereNull('products.sale_price_starts_at')->orWhere('products.sale_price_starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('products.sale_price_ends_at')->orWhere('products.sale_price_ends_at', '>', now()));
    }

    /**
     * The same three states as Inventory::availabilityOf().
     *
     * @param  Builder<Product>  $query
     */
    private function whereAvailability(Builder $query, string $state): void
    {
        $backorder = fn (Builder $q) => $q->where('stock_status', 'in_stock')->where('manage_stock', true)->where('stock_quantity', '<=', 0);

        match ($state) {
            'out_of_stock' => $query->whereHas('inventory', fn (Builder $q) => $q->where('stock_status', 'out_of_stock')),
            'on_backorder' => $query->whereHas('inventory', $backorder),
            'in_stock' => $query->whereDoesntHave('inventory', fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('stock_status', 'out_of_stock')->orWhere($backorder))),
        };
    }
}
