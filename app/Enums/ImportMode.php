<?php

namespace App\Enums;

/**
 * Stored in the `product_imports.mode` column. Products are matched by SKU.
 */
enum ImportMode: string
{
    case Create = 'create';
    case Update = 'update';
    case Upsert = 'upsert';

    public function label(): string
    {
        return match ($this) {
            self::Create => 'Create new',
            self::Update => 'Update existing',
            self::Upsert => 'Create and update',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Create => 'Only adds products whose SKU is not in your store yet.',
            self::Update => 'Only changes products whose SKU is already in your store.',
            self::Upsert => 'Adds new products and changes the ones you already have.',
        };
    }
}
