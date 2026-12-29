<?php

namespace App\Imports;

use App\Models\ProductImportRow;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Row;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

class ProductSheetImport implements OnEachRow, WithEvents, WithStartRow
{
    /** @var array<int, array<string, mixed>> */
    private array $rows = [];

    /**
     * @param  array<int, string>  $headers
     * @param  array<string, string|null>  $map  header => field
     */
    public function __construct(
        private int $importId,
        private string $sheet,
        private array $headers,
        private array $map,
        private bool $wooCommerce,
    ) {}

    public function startRow(): int
    {
        return 2;
    }

    public function onRow(Row $row): void
    {
        $raw = [];

        foreach ($row->getDelegate()->getCellIterator() as $column => $cell) {
            $value = $this->text($cell);

            if ($value !== '') {
                $index = Coordinate::columnIndexFromString($column) - 1;
                // Cells past the last column name are kept for the report.
                $raw[$this->headers[$index] ?? "(column {$column})"] = $value;
            }
        }

        if (array_filter($raw, fn ($value) => trim($value) !== '') === []) {
            return;
        }

        $value = function (string $field) use ($raw): ?string {
            $header = array_search($field, $this->map, true);
            $text = $header === false ? '' : trim($raw[$header] ?? '');

            return $text === '' ? null : Str::limit($text, 255, '');
        };

        $sheet = $this->sheet;
        $sku = $value('sku');
        $item = match ($sheet) {
            ProductImportRow::VARIANTS => $value('variant_sku'),
            ProductImportRow::ATTRIBUTES => $value('attribute_name'),
            default => null,
        };

        // WooCommerce lists variants between the products, as "variation".
        if ($this->wooCommerce && str_contains(strtolower((string) $value('product_type')), 'variation')) {
            $sheet = ProductImportRow::VARIANTS;
            $item = $sku;
            $sku = $value('parent_source_wc_id');
        }

        $this->rows[] = [
            'product_import_id' => $this->importId,
            'sheet' => $sheet,
            'row_number' => $row->getIndex(),
            'sku' => $sku,
            'item' => $item,
            'name' => $value($sheet === ProductImportRow::VARIANTS && $this->sheet === $sheet ? 'variant_name' : 'name') ?? $item,
            'status' => 'pending',
            'raw' => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (count($this->rows) >= 100) {
            $this->store();
        }
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn () => $this->store()];
    }

    /**
     * Rows already there are left alone, so a repeated job adds nothing.
     */
    private function store(): void
    {
        ProductImportRow::insertOrIgnore($this->rows);
        $this->rows = [];
    }

    private function text(Cell $cell): string
    {
        $value = $cell->getValue();

        // For a formula, take the result Excel saved with it.
        if ($cell->getDataType() === DataType::TYPE_FORMULA) {
            $value = $cell->getOldCalculatedValue() ?? '#VALUE!';
        }

        return match (true) {
            $value === null => '',
            $value instanceof RichText => $value->getPlainText(),
            is_bool($value) => $value ? '1' : '0',
            // Never 4.006E+12 for a barcode, or 0.1 as 0.1000000000000000055.
            is_float($value) => rtrim(rtrim(sprintf('%.10F', $value), '0'), '.'),
            default => (string) $value,
        };
    }
}
