<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of an uploaded file, kept exactly as it was in the file (`raw`).
 *
 * action: create or update, by whether the SKU is already in the store.
 * status: pending, valid, invalid, skipped (not for this import mode),
 *         imported or failed.
 */
#[Fillable(['sheet', 'row_number', 'sku', 'item', 'name', 'action', 'status', 'raw', 'errors', 'warnings', 'product_id'])]
class ProductImportRow extends Model
{
    public const PRODUCTS = 'Products';

    public const VARIANTS = 'Variants';

    public const ATTRIBUTES = 'Attributes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'raw' => 'array',
            'errors' => 'array',
            'warnings' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ProductImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(ProductImport::class, 'product_import_id');
    }
}
