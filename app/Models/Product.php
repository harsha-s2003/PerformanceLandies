<?php

namespace App\Models;

use App\Enums\ProductType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name', 'slug', 'sku', 'category_id', 'subcategory_id',
    'short_description', 'description',
    'regular_price', 'sale_price', 'cost_price',
    'product_type', 'weight', 'length', 'width', 'height',
    'status', 'is_featured',
    'meta_title', 'meta_description', 'meta_keywords',
])]
class Product extends Model
{
    use SoftDeletes;

    /**
     * Same defaults as the database, so a new model has them in memory.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'product_type' => 'simple',
        'status' => true,
        'is_featured' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_type' => ProductType::class,
            'regular_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'weight' => 'decimal:3',
            'length' => 'decimal:2',
            'width' => 'decimal:2',
            'height' => 'decimal:2',
            'status' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<CategorySubcategory, $this>
     */
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(CategorySubcategory::class, 'subcategory_id');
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
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }
}
