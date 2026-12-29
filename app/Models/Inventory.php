<?php

namespace App\Models;

use App\Enums\StockStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * When `manage_stock` is on, `stock_status` follows the quantity. When it is
 * off there is no quantity and the status is set by hand.
 */
#[Fillable([
    'product_variant_id', 'manage_stock', 'stock_quantity', 'stock_status',
    'low_stock_threshold', 'backorders_allowed', 'sold_individually',
])]
class Inventory extends Model
{
    protected $table = 'inventory';

    /**
     * Same defaults as the database, so a new model has them in memory.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'manage_stock' => false,
        'stock_status' => 'in_stock',
        'backorders_allowed' => false,
        'sold_individually' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'manage_stock' => 'boolean',
            'stock_quantity' => 'integer',
            'stock_status' => StockStatus::class,
            'low_stock_threshold' => 'integer',
            'backorders_allowed' => 'boolean',
            'sold_individually' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Inventory $inventory) {
            if ($inventory->manage_stock) {
                $inventory->stock_quantity ??= 0;
                $inventory->stock_status = $inventory->stock_quantity > 0 || $inventory->backorders_allowed
                    ? StockStatus::InStock
                    : StockStatus::OutOfStock;
            } else {
                $inventory->stock_quantity = null;
            }
        });
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * Still in stock, but at or under the low stock amount.
     *
     * @param  Builder<Inventory>  $query
     */
    public function scopeLowStock(Builder $query): void
    {
        $query->where('manage_stock', true)
            ->where('stock_quantity', '>', 0)
            ->whereNotNull('low_stock_threshold')
            ->whereColumn('stock_quantity', '<=', 'low_stock_threshold');
    }

    /**
     * What customers are told: in_stock, on_backorder or out_of_stock. Without
     * a stock record nothing limits the sale.
     */
    public static function availabilityOf(?self $inventory): string
    {
        return match (true) {
            $inventory?->stock_status === StockStatus::OutOfStock => 'out_of_stock',
            $inventory?->manage_stock && $inventory->stock_quantity <= 0 => 'on_backorder',
            default => 'in_stock',
        };
    }

    /**
     * The most one customer can order, or null for no limit.
     */
    public function maxQuantity(): ?int
    {
        return match (true) {
            $this->sold_individually => 1,
            $this->manage_stock && ! $this->backorders_allowed => max(0, $this->stock_quantity),
            default => null,
        };
    }

    public function isLow(): bool
    {
        return $this->manage_stock
            && $this->low_stock_threshold !== null
            && $this->stock_quantity > 0
            && $this->stock_quantity <= $this->low_stock_threshold;
    }
}
