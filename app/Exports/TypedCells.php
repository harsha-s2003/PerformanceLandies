<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * Text is always written as text: 00123 keeps its zeros, and text starting
 * with "=" is never run as a formula. Numbers stay numbers.
 */
trait TypedCells
{
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($value !== null && $value !== '') {
            $cell->setValueExplicit($value, is_int($value) || is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
        }

        return true;
    }
}
