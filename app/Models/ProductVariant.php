<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The JSON column is named `attributes`, which is also the name of Eloquent's
 * own internal array. Outside a model, $variant->attributes returns the JSON
 * data as expected. INSIDE a model class, $this->attributes is Eloquent's raw
 * array, so use $this->options() there instead.
 */
#[Fillable(['variant_name', 'sku', 'attributes', 'regular_price', 'sale_price', 'status'])]
class ProductVariant extends Model
{
    /**
     * Same defaults as the database, so a new model has them in memory.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'regular_price' => 'decimal:5',
            'sale_price' => 'decimal:5',
            'status' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The variant's size, color, etc.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->getAttributeValue('attributes') ?? [];
    }
}
