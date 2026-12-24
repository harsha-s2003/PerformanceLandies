<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class UniqueSlug
{
    /**
     * Turn a name into a slug not yet used by the given query, adding -2,
     * -3, ... when needed. Pass a query that includes trashed rows: they
     * still hold their slug in the database's unique index.
     */
    public static function make(Builder $query, string $name, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($name), 240, '');

        if ($base === '') {
            return '';
        }

        $slug = $base;

        for ($n = 2; self::taken($query, $slug, $ignoreId); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    private static function taken(Builder $query, string $slug, ?int $ignoreId): bool
    {
        return (clone $query)
            ->where('slug', $slug)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }
}
