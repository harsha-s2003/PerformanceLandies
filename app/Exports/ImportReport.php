<?php

namespace App\Exports;

use App\Models\ProductImport;
use App\Models\ProductImportRow;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The rows that were not imported, as they were in the file, with the
 * reasons. Correct them here and upload this same file again.
 */
class ImportReport implements Export, WithMultipleSheets
{
    public function __construct(private ProductImport $import) {}

    public function sheets(): array
    {
        $summary = $this->import->summary;
        $sheets = [];

        foreach ($summary['sheets'] ?? [] as $name => $sheet) {
            // WooCommerce variants came from the products sheet.
            $from = $summary['format'] === 'woocommerce' ? [ProductImportRow::PRODUCTS, ProductImportRow::VARIANTS] : [$name];
            $sheets[] = new ImportReportSheet($this->import, $name, $from, $sheet['headers']);
        }

        return $sheets;
    }
}
