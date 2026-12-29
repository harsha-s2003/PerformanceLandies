<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attribute_name', 'attribute_values', 'is_visible', 'is_global', 'sort_order'])]
class ProductAttribute extends Model
{
    /**
     * Offered on every product form, in this order.
     */
    public const STANDARD = ['PL-CATEGORY', 'ENGINE', 'MODEL', 'PL-YEAR'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attribute_values' => 'array',
            'is_visible' => 'boolean',
            'is_global' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
