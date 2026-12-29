<?php

namespace App\Models;

use App\Enums\ImportMode;
use App\Enums\ImportStatus;
use App\Services\ProductImport\InvalidProductFile;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Throwable;

/**
 * One uploaded product file and what became of it.
 */
#[Fillable([
    'user_id', 'file_name', 'file_path', 'file_hash', 'mode', 'create_missing', 'clear_blanks', 'status',
    'total_rows', 'checked_rows', 'processed_rows', 'created_products', 'updated_products',
    'pictures_total', 'pictures_done', 'pictures_failed', 'summary', 'error', 'finished_at',
])]
class ProductImport extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => ImportMode::class,
            'status' => ImportStatus::class,
            'create_missing' => 'boolean',
            'clear_blanks' => 'boolean',
            'summary' => 'array',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ProductImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(ProductImportRow::class);
    }

    /**
     * Images of the imported products whose file is still missing.
     *
     * @return Builder<ProductMultiimage>
     */
    public function missingPictures(): Builder
    {
        return ProductMultiimage::query()
            ->whereNull('image_path')
            ->whereIn('product_id', $this->rows()->whereNotNull('product_id')->select('product_id'));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function addToSummary(array $values): void
    {
        $this->update(['summary' => array_replace($this->summary ?? [], $values)]);
    }

    /**
     * Stop with an error. Work already done stays; see canContinue().
     */
    public function fail(?Throwable $e): void
    {
        if (! $this->status->isWorking()) {
            return;
        }

        $this->update([
            'status' => ImportStatus::Failed,
            'error' => $e instanceof InvalidProductFile
                ? $e->getMessage()
                : __('The import stopped because of a system error. The details are in the log file.'),
            'summary' => array_replace($this->summary ?? [], ['stopped_at' => $this->status->value]),
            'finished_at' => now(),
        ]);
    }

    /**
     * An import that stopped halfway can go on with the rows that are left.
     */
    public function canContinue(): bool
    {
        return $this->status === ImportStatus::Failed && $this->total_rows > 0;
    }

    /**
     * The numbers shown on the preview and in the final report.
     *
     * @return array{valid: int, invalid: int, skipped: int, imported: int, failed: int, new: int, existing: int, to_update: int}
     */
    public function counts(): array
    {
        $rows = $this->rows()->toBase()
            ->selectRaw('sheet, status, action, count(*) as total')
            ->groupBy('sheet', 'status', 'action')
            ->get();

        $status = fn (string ...$status) => (int) $rows->whereIn('status', $status)->sum('total');
        $products = $rows->where('sheet', ProductImportRow::PRODUCTS);

        return [
            // Imported and failed rows were valid when they were checked.
            'valid' => $status('valid', 'imported', 'failed'),
            'invalid' => $status('invalid'),
            'skipped' => $status('skipped'),
            'imported' => $status('imported'),
            'failed' => $status('failed'),
            // Products that will be, or were, added and changed. `existing` also
            // counts the ones with errors.
            'new' => (int) $products->where('action', 'create')->whereIn('status', ['valid', 'imported', 'failed'])->sum('total'),
            'existing' => (int) $products->where('action', 'update')->sum('total'),
            'to_update' => (int) $products->where('action', 'update')->whereIn('status', ['valid', 'imported', 'failed'])->sum('total'),
        ];
    }
}
