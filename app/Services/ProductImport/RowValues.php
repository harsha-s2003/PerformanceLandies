<?php

namespace App\Services\ProductImport;

use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Reads the values of one row by field name, turning text into numbers,
 * dates and lists. Everything that is wrong is collected in $errors.
 */
class RowValues
{
    public const BAR = '/(?<!\\\\)\|/';

    private const YES = ['1', 'yes', 'y', 'true'];

    private const NO = ['0', 'no', 'n', 'false'];

    private const EXCEL_ERRORS = ['#REF!', '#VALUE!', '#NAME?', '#N/A', '#DIV/0!', '#NUM!', '#NULL!'];

    /** @var array<int, string> */
    public array $errors = [];

    /** @var array<int, string> */
    public array $warnings = [];

    /** @var array<string, string> field => untrimmed text; blank cells are '' */
    private array $values = [];

    /** @var array<string, string> field => its header in the file */
    private array $headers = [];

    /**
     * @param  array<string, string>  $raw  header => text, blank cells left out
     * @param  array<string, string|null>  $map  header => field
     */
    public function __construct(array $raw, array $map, public readonly bool $wooCommerce = false)
    {
        foreach ($map as $header => $field) {
            $value = $raw[$header] ?? '';

            if (in_array(trim($value), self::EXCEL_ERRORS, true)) {
                $this->errors[] = __(':column: the cell has an Excel error (:value).', ['column' => $header, 'value' => trim($value)]);
                $value = '';
            }

            if ($field !== null) {
                // WooCommerce puts a quote before text that looks like a formula.
                $this->values[$field] = $wooCommerce ? preg_replace("/^'(?=[=+\-@])/", '', $value) : $value;
                $this->headers[$field] = $header;
            }
        }

        foreach (array_diff_key($raw, $map) as $value) {
            $this->errors[] = __('There is a value past the last column (":value"). The row may be broken.', ['value' => mb_strimwidth(trim($value), 0, 40, '…')]);
        }
    }

    /**
     * Is there a column for it in the file, filled or not?
     */
    public function has(string $field): bool
    {
        return isset($this->values[$field]);
    }

    public function filled(string $field): bool
    {
        return $this->get($field) !== '';
    }

    public function get(string $field): string
    {
        return trim($this->values[$field] ?? '');
    }

    /**
     * Fields with a column in the file that start with a prefix.
     *
     * @return array<int, string>
     */
    public function fields(string $prefix): array
    {
        return array_values(array_filter(array_keys($this->values), fn (string $field) => str_starts_with($field, $prefix)));
    }

    public function error(string $field, string $message): void
    {
        $this->errors[] = $this->header($field).': '.$message;
    }

    public function warn(string $field, string $message): void
    {
        $this->warnings[] = $this->header($field).': '.$message;
    }

    /**
     * The column name in the file, or in our format when the file lacks it.
     */
    private function header(string $field): string
    {
        return $this->headers[$field] ?? (ProductColumns::PRODUCTS + ProductColumns::VARIANTS)[$field][0] ?? $field;
    }

    public function text(string $field, int $max): ?string
    {
        $value = $this->get($field);

        if (mb_strlen($value) > $max) {
            $this->error($field, __('too long (:length letters, the most is :max).', ['length' => mb_strlen($value), 'max' => $max]));
        }

        return $value === '' ? null : $value;
    }

    /**
     * A long text, joined from its "Description 2", ... columns.
     */
    public function longText(string $field, int $max): ?string
    {
        $text = $this->values[$field] ?? '';

        for ($part = 2; $this->has("{$field}:{$part}"); $part++) {
            $text .= $this->values["{$field}:{$part}"];
        }

        if ($this->wooCommerce) {
            // WooCommerce writes a line break as \n and a real \n as \\n. Of a
            // Windows line break it leaves half: that and the \n are one.
            $text = str_replace("\n\\n", '\n', $text);
            $text = implode('\n', array_map(fn (string $piece) => str_replace('\n', "\n", $piece), explode('\\\\n', $text)));
        }

        if (mb_strlen($text) > $max) {
            $this->error($field, __('too long (:length letters, the most is :max).', ['length' => mb_strlen($text), 'max' => $max]));
        }

        return trim($text) === '' ? null : $text;
    }

    public function yesNo(string $field): ?bool
    {
        $value = mb_strtolower($this->get($field));

        if ($value === '' || in_array($value, self::YES, true) || in_array($value, self::NO, true)) {
            return $value === '' ? null : in_array($value, self::YES, true);
        }

        $this->error($field, __('":value" is not Yes or No.', ['value' => $value]));

        return null;
    }

    /**
     * One of the allowed words.
     *
     * @param  array<int, string>  $allowed
     */
    public function choice(string $field, array $allowed): ?string
    {
        $value = mb_strtolower($this->get($field));

        if ($value !== '' && ! in_array($value, $allowed, true)) {
            $this->error($field, __('":value" is not allowed. Use :allowed.', ['value' => $this->get($field), 'allowed' => implode(', ', $allowed)]));

            return null;
        }

        return $value === '' ? null : $value;
    }

    /**
     * A number of 0 or more, as text so that no digit is lost.
     */
    public function decimal(string $field, int $decimals, float $max): ?string
    {
        $value = $this->get($field);

        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $value)) {
            $value = str_replace(',', '', $value);
        }

        if ($value === '') {
            return null;
        }

        if (! preg_match('/^\d*\.?\d+$|^\d+\.$/', $value)) {
            $this->error($field, __('":value" is not a number like 1234.50, of 0 or more.', ['value' => mb_strimwidth($value, 0, 40, '…')]));

            return null;
        }

        [$whole, $fraction] = explode('.', $value.'.');
        $fraction = rtrim($fraction, '0');

        if (strlen($fraction) > $decimals) {
            $rounded = number_format((float) $value, $decimals, '.', '');
            $this->warn($field, __(':value is rounded to :rounded.', ['value' => $value, 'rounded' => $rounded]));
            $value = $rounded;
        }

        if ((float) $value > $max) {
            $this->error($field, __(':value is too large.', ['value' => $value]));

            return null;
        }

        return $value;
    }

    public function integer(string $field, int $max = 2_000_000_000, bool $negative = false): ?int
    {
        $value = $this->get($field);

        if ($value === '') {
            return null;
        }

        if (! preg_match($negative ? '/^-?\d+(\.0*)?$/' : '/^\d+(\.0*)?$/', $value) || abs((float) $value) > $max) {
            $this->error($field, $negative
                ? __('":value" is not a whole number.', ['value' => $value])
                : __('":value" is not a whole number of 0 or more.', ['value' => $value]));

            return null;
        }

        return (int) $value;
    }

    /**
     * A date as year-month-day, or a real Excel date cell.
     */
    public function date(string $field, bool $endOfDay = false): ?string
    {
        $value = $this->get($field);

        if ($value === '') {
            return null;
        }

        // Excel keeps a date as the number of days since 1900.
        if (is_numeric($value) && (float) $value >= 20000 && (float) $value < 100000) {
            $date = DateTimeImmutable::createFromMutable(Date::excelToDateTimeObject((float) $value));
            $value = $date->format(floor((float) $value) == (float) $value ? 'Y-m-d' : 'Y-m-d H:i:s');
        }

        foreach (['!Y-m-d', '!Y-m-d H:i', '!Y-m-d H:i:s', '!Y-m-d\TH:i:s', '!Y-m-d\TH:i:sP'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);

            if ($date && ! array_sum(array_intersect_key(DateTimeImmutable::getLastErrors() ?: [], ['warning_count' => 1, 'error_count' => 1]))) {
                $date = $format === '!Y-m-d' && $endOfDay ? $date->setTime(23, 59, 59) : $date;

                return $date->format('Y-m-d H:i:s');
            }
        }

        $this->error($field, __('":value" is not a date like 2027-01-31.', ['value' => $value]));

        return null;
    }

    /**
     * Names separated by commas; "\," is a comma inside a name.
     *
     * @return array<int, string>
     */
    public function names(string $field): array
    {
        return $this->split('/(?<!\\\\),/', $this->get($field));
    }

    /**
     * Links and file names, separated by a comma and a space.
     *
     * @return array<int, string>
     */
    public function links(string $field): array
    {
        return $this->split('/(?<!\\\\),(?:\s+|(?=https?:))|\s*\R\s*/', $this->get($field));
    }

    /**
     * Values separated by "|"; "\|" is a bar inside a value. WooCommerce also uses commas.
     *
     * @return array<int, string>
     */
    public function values(string $field): array
    {
        $text = $this->get($field);

        return $this->wooCommerce && ! str_contains($text, '|') ? $this->names($field) : $this->split(self::BAR, $text);
    }

    /**
     * @return array<int, string>
     */
    private function split(string $pattern, string $text): array
    {
        $parts = array_map(fn (string $part) => trim(str_replace(['\,', '\|'], [',', '|'], $part)), preg_split($pattern, $text) ?: []);
        $unique = [];

        foreach ($parts as $part) {
            if ($part !== '') {
                $unique[mb_strtolower($part)] ??= $part;
            }
        }

        return array_values($unique);
    }
}
