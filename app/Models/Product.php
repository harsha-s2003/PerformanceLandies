<?php

namespace App\Models;

use App\Enums\ProductType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'source_wc_id', 'name', 'slug', 'sku', 'gtin', 'mpn',
    'product_type', 'is_virtual', 'is_downloadable', 'published', 'is_featured', 'catalog_visibility', 'status',
    'short_description', 'description',
    'regular_price', 'sale_price', 'sale_price_starts_at', 'sale_price_ends_at', 'cost_price', 'tax_status', 'tax_class',
    'weight', 'length', 'width', 'height', 'shipping_class',
    'commodity_code', 'country_of_origin', 'customs_description',
    'allow_customer_reviews', 'purchase_note', 'download_limit', 'download_expiry_days',
    'parent_source_wc_id', 'grouped_products', 'upsells', 'cross_sells', 'external_url', 'button_text', 'position',
    'meta_title', 'meta_description', 'meta_keywords',
])]
class Product extends Model
{
    use SoftDeletes;

    /** What the product list and the export can be narrowed down by. */
    public const FILTERS = ['search', 'category', 'brand', 'type', 'stock', 'status'];

    /**
     * Same defaults as the database, so a new model has them in memory.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'product_type' => 'simple',
        'is_virtual' => false,
        'is_downloadable' => false,
        'published' => true,
        'is_featured' => false,
        'catalog_visibility' => 'visible',
        'tax_status' => 'taxable',
        'allow_customer_reviews' => true,
        'position' => 0,
        'status' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_type' => ProductType::class,
            'is_virtual' => 'boolean',
            'is_downloadable' => 'boolean',
            'published' => 'boolean',
            'is_featured' => 'boolean',
            'regular_price' => 'decimal:5',
            'sale_price' => 'decimal:5',
            'cost_price' => 'decimal:5',
            'sale_price_starts_at' => 'datetime',
            'sale_price_ends_at' => 'datetime',
            'weight' => 'decimal:4',
            'length' => 'decimal:4',
            'width' => 'decimal:4',
            'height' => 'decimal:4',
            'allow_customer_reviews' => 'boolean',
            'grouped_products' => 'array',
            'upsells' => 'array',
            'cross_sells' => 'array',
            'status' => 'boolean',
        ];
    }

    /**
     * category: an id, or "none". stock: in_stock, out_of_stock or low.
     * status: published, draft, active or inactive. Blank means all.
     *
     * @param  Builder<Product>  $query
     * @param  array<string, string|null>  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        [$search, $category, $brand, $type, $stock, $status] = array_map(fn (string $name) => trim($filters[$name] ?? ''), self::FILTERS);

        $query
            ->when($search !== '', fn (Builder $q) => $q->search($search))
            ->when($category === 'none', fn (Builder $q) => $q->whereDoesntHave('categories'))
            ->when(ctype_digit($category), fn (Builder $q) => $q->whereHas('categories', fn (Builder $q) => $q->whereKey((int) $category)))
            ->when(ctype_digit($brand), fn (Builder $q) => $q->whereHas('brands', fn (Builder $q) => $q->whereKey((int) $brand)))
            ->when($type !== '', fn (Builder $q) => $q->where('product_type', $type))
            ->when($stock === 'low', fn (Builder $q) => $q->whereHas('inventory', fn (Builder $q) => $q->lowStock()))
            ->when(in_array($stock, ['in_stock', 'out_of_stock'], true), fn (Builder $q) => $q->whereHas('inventory', fn (Builder $q) => $q->where('stock_status', $stock)))
            ->when(in_array($status, ['published', 'draft'], true), fn (Builder $q) => $q->where('published', $status === 'published'))
            ->when(in_array($status, ['active', 'inactive'], true), fn (Builder $q) => $q->where('status', $status === 'active'));
    }

    /**
     * Name, SKU (its own or a variant's), GTIN or MPN.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        $query->where(function (Builder $q) use ($search) {
            $like = "%{$search}%";

            $q->whereAny(['name', 'sku', 'gtin', 'mpn'], 'like', $like)
                ->orWhereHas('variants', fn (Builder $q) => $q->where('sku', 'like', $like));
        });
    }

    /**
     * What customers may open. Lists narrow this down with listed().
     *
     * @param  Builder<Product>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('products.published', true)->where('products.status', true);
    }

    /**
     * What customers find in the shop or, with $searching, in search results.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeListed(Builder $query, bool $searching = false): void
    {
        $query->available()->whereIn('products.catalog_visibility', ['visible', $searching ? 'search' : 'catalog']);
    }

    public function isOnSale(): bool
    {
        return $this->sale_price !== null
            && ($this->sale_price_starts_at === null || $this->sale_price_starts_at->isPast())
            && ($this->sale_price_ends_at === null || $this->sale_price_ends_at->isFuture());
    }

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_product')->withTimestamps();
    }

    /**
     * @return BelongsToMany<CategorySubcategory, $this>
     */
    public function subcategories(): BelongsToMany
    {
        return $this->belongsToMany(CategorySubcategory::class, 'category_subcategory_product', relatedPivotKey: 'subcategory_id')->withTimestamps();
    }

    /**
     * @return HasMany<ProductMultiimage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductMultiimage::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasOne<ProductMultiimage, $this>
     */
    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductMultiimage::class)->where('is_primary', true);
    }

    /**
     * Specifications such as ENGINE or MODEL. Not named attributes(), which
     * would clash with Eloquent's own $attributes.
     *
     * @return HasMany<ProductAttribute, $this>
     */
    public function productAttributes(): HasMany
    {
        return $this->hasMany(ProductAttribute::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * All stock records: the product's own and any for its variants.
     *
     * @return HasMany<Inventory, $this>
     */
    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    /**
     * The product's own stock record.
     *
     * @return HasOne<Inventory, $this>
     */
    public function inventory(): HasOne
    {
        return $this->hasOne(Inventory::class)->whereNull('product_variant_id');
    }

    /**
     * @return BelongsToMany<Brand, $this>
     */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'product_brands')->withTimestamps();
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'product_tags')->withTimestamps();
    }
}
