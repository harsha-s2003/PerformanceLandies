<?php

namespace App\Imports;

use App\Enums\ImportStatus;
use App\Jobs\RunProductImport;
use App\Models\ProductImport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Events\AfterImport;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use Throwable;

/**
 * Copies an uploaded file into product_import_rows, a part at a time in the
 * background. Nothing is checked or saved to the products yet.
 *
 * Values stay text, so an SKU like 00123 keeps its zeros.
 */
class ProductFileImport extends StringValueBinder implements Import, ShouldQueue, SkipsUnknownSheets, WithChunkReading, WithCustomCsvSettings, WithCustomValueBinder, WithEvents, WithMultipleSheets
{
    public int $tries = 3;

    public int $timeout = 80;

    /**
     * @param  array<string, mixed>  $layout  what ProductFile::inspect() found
     */
    public function __construct(private int $importId, private array $layout) {}

    public function sheets(): array
    {
        $sheets = [];

        foreach ($this->layout['sheets'] as $name => $sheet) {
            $sheets[$sheet['source']] = new ProductSheetImport(
                $this->importId, $name, $sheet['headers'], $sheet['map'], $this->layout['format'] === 'woocommerce',
            );
        }

        return $sheets;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function getCsvSettings(): array
    {
        return [
            'delimiter' => $this->layout['csv']['delimiter'] ?? ',',
            'input_encoding' => $this->layout['csv']['encoding'] ?? 'UTF-8',
            // The CSV standard has no escape character; a backslash is text.
            'escape_character' => '',
        ];
    }

    public function onUnknownSheet(string|int $sheetName): void {}

    public function registerEvents(): array
    {
        return [
            AfterImport::class => function () {
                // Unless the admin cancelled it meanwhile.
                ProductImport::whereKey($this->importId)->where('status', ImportStatus::Reading)
                    ->update(['status' => ImportStatus::Checking]);

                RunProductImport::dispatch($this->importId);
            },
        ];
    }

    public function failed(Throwable $e): void
    {
        ProductImport::find($this->importId)?->fail($e);
    }
}
