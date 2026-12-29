<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * `image_path` holds a path on the public disk, e.g. "products/abc.jpg". It is
 * null for an imported image whose file is not here yet; `original_url` then
 * says where it should come from.
 */
#[Fillable(['image_path', 'original_url', 'alt_text', 'sort_order', 'is_primary'])]
class ProductMultiimage extends Model
{
    /**
     * Same defaults as the database, so a new model has them in memory.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'sort_order' => 0,
        'is_primary' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
        ];
    }

    /**
     * Address of the picture, or null while its file is missing.
     */
    public function url(): ?string
    {
        return $this->image_path === null ? null : asset('storage/'.$this->image_path);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
