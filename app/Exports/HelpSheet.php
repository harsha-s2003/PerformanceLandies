<?php

namespace App\Exports;

use App\Models\ProductImportRow;
use App\Services\ProductImport\ProductColumns;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Explains every column. The import does not read this sheet.
 */
class HelpSheet implements FromArray, WithColumnWidths, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle
{
    use TypedCells;

    public function title(): string
    {
        return 'Help';
    }

    public function headings(): array
    {
        return [__('Sheet'), __('Column'), __('How to fill it in')];
    }

    public function array(): array
    {
        $rows = [];

        foreach ([ProductImportRow::PRODUCTS, ProductImportRow::VARIANTS, ProductImportRow::ATTRIBUTES] as $sheet) {
            foreach (ProductColumns::for($sheet) as [$header, , $help]) {
                $rows[] = [$sheet, $header, $help];
            }
        }

        return [
            [__('All'), '', __('One product, variant or attribute in each row. Do not change the column names in the first row.')],
            [__('All'), '', __('When you update products, an empty cell keeps the value the product already has. You may also delete columns you do not need, but keep SKU.')],
            ...$rows,
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 26, 'C' => 110];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
