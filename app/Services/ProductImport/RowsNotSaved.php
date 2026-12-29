<?php

namespace App\Services\ProductImport;

use RuntimeException;

/**
 * The rows of one product cannot be saved, for reasons to show the admin.
 */
class RowsNotSaved extends RuntimeException
{
    /**
     * @param  array<int, string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }
}
