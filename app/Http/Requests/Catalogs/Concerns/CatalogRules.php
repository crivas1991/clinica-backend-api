<?php

namespace App\Http\Requests\Catalogs\Concerns;

use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Validation helpers shared by the catalog requests.
 */
trait CatalogRules
{
    /**
     * Reference to another catalog: it must be active, unless it is the one the record already
     * has (it may have been deactivated since, and editing must not force a change).
     */
    protected static function activeOrCurrent(string $table, ?int $currentId): Exists
    {
        return Rule::exists($table, 'id')->where(fn (Builder $query) => $query
            ->where('is_active', true)
            ->when($currentId, fn (Builder $query, int $id) => $query->orWhere('id', $id)));
    }

    /** Collapses repeated spaces and trims; empty text becomes null. */
    protected static function cleanText(mixed $value): mixed
    {
        return is_string($value) ? (preg_replace('/\s+/u', ' ', trim($value)) ?: null) : $value;
    }
}
