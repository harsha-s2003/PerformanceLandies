<?php

namespace App\Services\ProductImport;

use App\Models\ProductImportRow;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Throwable;
use ZipArchive;

/**
 * Looks at an uploaded file before it is read: is it really a spreadsheet,
 * which sheets does it have, and what does each column mean?
 */
class ProductFile
{
    /** An .xlsx is a zip; a small one can unpack to something enormous. */
    private const MAX_UNPACKED_BYTES = 1024 ** 3;

    private const MAX_COLUMNS = 300;

    /**
     * @return array{format: string, csv: array{delimiter: string, encoding: string}|null, sheets: array<string, array{source: string|int, headers: array<int, string>, map: array<string, string|null>}>}
     *
     * @throws InvalidProductFile
     */
    public function inspect(string $path): array
    {
        $csv = $this->isZip($path) ? null : $this->csvSettings($path);

        if (! $csv) {
            $this->checkWorkbook($path);
        }

        $sheets = [];

        foreach ($this->headerRows($path, $csv) as $source => $headers) {
            $name = $this->sheetName($source, $sheets === [], $csv !== null);

            if ($name && ! isset($sheets[$name]) && array_filter($headers, fn ($h) => $h !== '') !== []) {
                $headers = $this->uniqueHeaders($headers);
                $sheets[$name] = [
                    'source' => $csv ? 0 : $source,
                    'headers' => $headers,
                    'map' => ProductColumns::map($name, $headers),
                ];
            }
        }

        if ($sheets === []) {
            throw new InvalidProductFile(__('The file is empty, or its first row has no column names.'));
        }

        foreach ($sheets as $name => $sheet) {
            if (! in_array('sku', $sheet['map'], true)) {
                throw new InvalidProductFile(__('The :sheet sheet has no ":column" column in its first row. Products are matched by SKU, so it is needed.', [
                    'sheet' => $name,
                    'column' => ProductColumns::header($name, 'sku'),
                ]));
            }
        }

        $first = $sheets[ProductImportRow::PRODUCTS]['headers'] ?? [];

        return [
            'format' => ProductColumns::isWooCommerce($first) ? 'woocommerce' : 'template',
            'csv' => $csv,
            'sheets' => $sheets,
        ];
    }

    private function isZip(string $path): bool
    {
        return file_get_contents($path, length: 4) === "PK\x03\x04";
    }

    private function checkWorkbook(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true || $zip->locateName('xl/workbook.xml') === false) {
            throw new InvalidProductFile(__('This is not an Excel file. Save it as .xlsx or .csv and try again.'));
        }

        $size = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'] ?? 0;
        }

        $zip->close();

        if ($size > self::MAX_UNPACKED_BYTES) {
            throw new InvalidProductFile(__('This Excel file is too large when unpacked. Split it into smaller files.'));
        }
    }

    /**
     * @return array{delimiter: string, encoding: string}
     */
    private function csvSettings(string $path): array
    {
        $file = fopen($path, 'rb');
        $header = (string) fgets($file);
        $utf8 = true;

        for ($line = $header; $line !== false; $line = fgets($file)) {
            if (str_contains($line, "\0")) {
                fclose($file);

                throw new InvalidProductFile(__('This is not a CSV or Excel file. Save it as .xlsx or .csv and try again.'));
            }

            $utf8 = $utf8 && mb_check_encoding($line, 'UTF-8');
        }

        fclose($file);

        $counts = array_map(fn (string $d) => substr_count($header, $d), [',' => ',', ';' => ';', "\t" => "\t"]);
        arsort($counts);

        return ['delimiter' => (string) array_key_first($counts), 'encoding' => $utf8 ? 'UTF-8' : 'Windows-1252'];
    }

    /**
     * The first row of every sheet.
     *
     * @param  array{delimiter: string, encoding: string}|null  $csv
     * @return array<string, array<int, string>>
     */
    private function headerRows(string $path, ?array $csv): array
    {
        try {
            $reader = $this->reader($csv);
            $reader->setReadDataOnly(true);
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row === 1;
                }
            });

            $book = $reader->load($path);
            $rows = [];

            foreach ($book->getAllSheets() as $sheet) {
                $headers = [];

                foreach ($sheet->getRowIterator(1, 1) as $row) {
                    foreach ($row->getCellIterator() as $cell) {
                        $headers[] = trim(ltrim((string) $cell->getValueString(), "\u{FEFF}"));
                    }
                }

                $rows[$sheet->getTitle()] = $headers;
            }

            $book->disconnectWorksheets();
        } catch (Throwable $e) {
            report($e);

            throw new InvalidProductFile(__('The file could not be opened. It may be damaged or protected with a password.'));
        }

        foreach ($rows as $title => $headers) {
            while ($headers !== [] && end($headers) === '') {
                array_pop($headers);
            }

            if (count($headers) > self::MAX_COLUMNS) {
                throw new InvalidProductFile(__('The file has more than :max columns.', ['max' => self::MAX_COLUMNS]));
            }

            $rows[$title] = $headers;
        }

        return $rows;
    }

    /**
     * @param  array{delimiter: string, encoding: string}|null  $csv
     */
    private function reader(?array $csv): IReader
    {
        return $csv
            ? (new Csv)->setDelimiter($csv['delimiter'])->setInputEncoding($csv['encoding'])->setEscapeCharacter('')
            : new Xlsx;
    }

    /**
     * Which of our sheets is this? The first sheet holds the products when
     * no sheet has that name; others with unknown names are left alone.
     */
    private function sheetName(string $title, bool $first, bool $csv): ?string
    {
        foreach ([ProductImportRow::PRODUCTS, ProductImportRow::VARIANTS, ProductImportRow::ATTRIBUTES] as $name) {
            if (! $csv && strcasecmp(trim($title), $name) === 0) {
                return $name;
            }
        }

        return $first ? ProductImportRow::PRODUCTS : null;
    }

    /**
     * Two columns with one name would overwrite each other.
     *
     * @param  array<int, string>  $headers
     * @return array<int, string>
     */
    private function uniqueHeaders(array $headers): array
    {
        $seen = [];

        return array_map(function (string $header) use (&$seen) {
            $header = $header === '' ? '(no name)' : $header;
            $seen[$header] = ($seen[$header] ?? 0) + 1;

            return $seen[$header] === 1 ? $header : "{$header} ({$seen[$header]})";
        }, $headers);
    }
}
