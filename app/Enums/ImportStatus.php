<?php

namespace App\Enums;

/**
 * Stored in the `product_imports.status` column, in the order an import
 * goes through them.
 */
enum ImportStatus: string
{
    case Reading = 'reading';
    case Checking = 'checking';
    case Ready = 'ready';
    case Importing = 'importing';
    case Pictures = 'pictures';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Reading => 'Reading the file',
            self::Checking => 'Checking rows',
            self::Ready => 'Waiting for your OK',
            self::Importing => 'Importing',
            self::Pictures => 'Getting pictures',
            self::Completed => 'Finished',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Is a background job supposed to be busy with it?
     */
    public function isWorking(): bool
    {
        return in_array($this, [self::Reading, self::Checking, self::Importing, self::Pictures], true);
    }
}
