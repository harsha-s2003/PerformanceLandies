<?php

namespace App\Exports;

use App\Models\ProductImport;
use App\Services\ProductImport\ProductColumns;
use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ImportReportSheet implements FromGenerator, WithColumnWidths, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle
{
    use TypedCells;

    /** @var array<int, string> */
    private array $headers;

    /**
     * @param  array<int, string>  $sheets  which of our sheets the rows belong to
     * @param  array<int, string>  $headers
     */
    public function __construct(private ProductImport $import, private string $name, private array $sheets, array $headers)
    {
        // A corrected report that is uploaded again has these already.
        $this->headers = array_values(array_diff($headers, ProductColumns::REPORT));
    }

    public function title(): string
    {
        return $this->name;
    }

    public function headings(): array
    {
        return [...ProductColumns::REPORT, ...$this->headers];
    }

    public function generator(): Generator
    {
        $rows = $this->import->rows()
            ->whereIn('sheet', $this->sheets)
            ->whereIn('status', ['invalid', 'skipped', 'failed'])
            ->lazyById(500);

        foreach ($rows as $row) {
            $outside = array_diff_key($row->raw, array_flip($this->headers), array_flip(ProductColumns::REPORT));

            yield [
                $row->row_number,
                implode("\n", $row->errors ?? $row->warnings ?? []),
                ...array_map(fn (string $header) => $row->raw[$header] ?? null, $this->headers),
                ...array_values($outside),
            ];
        }
    }

    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 70, 'C' => 24, 'D' => 24, 'E' => 24, 'F' => 40];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('C2');

        return [1 => ['font' => ['bold' => true]]];
    }
}
