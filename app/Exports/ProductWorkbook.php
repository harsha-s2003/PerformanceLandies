<?php

namespace App\Exports;

use App\Models\Product;
use App\Models\ProductImportRow;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Products in the format the import reads: one sheet for the products, one
 * for their variants and one for attributes without a column of their own.
 * Without a query it is the empty template.
 */
class ProductWorkbook implements Export, WithMultipleSheets
{
    /**
     * @param  Builder<Product>|null  $products
     */
    public function __construct(private ?Builder $products = null) {}

    public function sheets(): array
    {
        return [
            new ProductSheet(ProductImportRow::PRODUCTS, $this->products),
            new ProductSheet(ProductImportRow::VARIANTS, $this->products),
            new ProductSheet(ProductImportRow::ATTRIBUTES, $this->products),
            new HelpSheet,
        ];
    }
}
