<?php

namespace App\Enums;

/**
 * Stored in the `products.product_type` column.
 */
enum ProductType: string
{
    case Simple = 'simple';
    case Variable = 'variable';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
