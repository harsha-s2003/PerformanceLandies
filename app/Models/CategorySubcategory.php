<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * `category_id` is not fillable: subcategories are created through
 * $category->subcategories()->create(), which sets it.
 */
#[Fillable([
    'name', 'slug', 'description', 'image',
    'meta_title', 'meta_description', 'meta_keywords',
    'status', 'sort_order',
])]
class CategorySubcategory extends Model
{
    use SoftDeletes;

    protected $table = 'category_subcategory';

    /**
     * Same defaults as the database, so a new model has them in memory.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'boolean',
            'sort_order' => 'integer',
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
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'subcategory_id');
    }
}
