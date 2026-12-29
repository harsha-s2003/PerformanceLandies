<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name', 'slug', 'description', 'image',
    'meta_title', 'meta_description', 'meta_keywords',
    'status', 'sort_order',
])]
class Category extends Model
{
    use SoftDeletes;

    protected $table = 'category';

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
     * @return HasMany<CategorySubcategory, $this>
     */
    public function subcategories(): HasMany
    {
        return $this->hasMany(CategorySubcategory::class);
    }

    /**
     * Every product in this category, including those in its subcategories:
     * a product in a subcategory is always linked to the parent as well.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'category_product')->withTimestamps();
    }
}
