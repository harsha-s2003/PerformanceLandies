<?php

namespace App\Services\ProductImport;

/**
 * A row of the file turned into what would be saved.
 */
class PreparedRow
{
    /**
     * @param  array<string, mixed>  $data  columns of the product, variant or attribute
     * @param  array<string, mixed>  $related  parts of the product, by name instead of id
     * @param  array<int, string>  $errors
     * @param  array<int, string>  $warnings
     */
    public function __construct(
        public array $data,
        public array $related,
        public array $errors,
        public array $warnings,
    ) {}
}
