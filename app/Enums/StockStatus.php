<?php

namespace App\Enums;

/**
 * Stored in the `inventory.stock_status` column.
 */
enum StockStatus: string
{
    case InStock = 'in_stock';
    case OutOfStock = 'out_of_stock';

    public function label(): string
    {
        return match ($this) {
            self::InStock => 'In stock',
            self::OutOfStock => 'Out of stock',
        };
    }
}
