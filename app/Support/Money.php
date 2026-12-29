<?php

namespace App\Support;

/**
 * Prices are stored with 5 decimals (the imported catalogue needs them).
 * These helpers show them without inventing or dropping digits.
 */
class Money
{
    public const SYMBOL = '$';

    /**
     * For a form field: "500.00000" => "500.00", "1105.22730" => "1105.2273".
     */
    public static function input(string|int|float|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        [$whole, $decimals] = explode('.', $amount.'.') + [1 => ''];

        return $whole.'.'.str_pad(rtrim($decimals, '0'), 2, '0');
    }

    /**
     * For display, rounded to cents: "$1,105.23". The stored price is unchanged.
     */
    public static function format(string|int|float|null $amount): string
    {
        return $amount === null ? '—' : self::SYMBOL.number_format((float) $amount, 2);
    }
}
