<?php

namespace App\Enums;

/**
 * Stored in the `products.product_type` column.
 */
enum ProductType: string
{
    case Simple = 'simple';
    case Variable = 'variable';

    // Only for imported WooCommerce products: the admin form does not offer
    // these two, but keeps them on a product that already has one.
    case Grouped = 'grouped';
    case External = 'external';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
