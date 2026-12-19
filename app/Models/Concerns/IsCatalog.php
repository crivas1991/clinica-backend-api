<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Common behavior of catalog models (branches, doctors, services, …): they are never deleted,
 * only deactivated (`is_active`), and their lists share the same search and status filters.
 *
 * The model must have a boolean `is_active` column.
 */
trait IsCatalog
{
    /**
     * Columns searched by `search()`. Override in the model when needed.
     *
     * @return list<string>
     */
    protected function searchableColumns(): array
    {
        return ['name'];
    }

    public function initializeIsCatalog(): void
    {
        $this->mergeCasts(['is_active' => 'boolean']);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where($this->qualifyColumn('is_active'), true);
    }

    /**
     * Case-insensitive "contains" search. Wildcards typed by the user are escaped and the value
     * always goes as a binding.
     *
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $query) use ($like) {
            foreach ($this->searchableColumns() as $column) {
                $query->orWhereLike($this->qualifyColumn($column), $like, caseSensitive: false);
            }
        });
    }

    /**
     * @param  Builder<static>  $query
     * @param  'active'|'inactive'|null  $status
     */
    public function scopeStatus(Builder $query, ?string $status): void
    {
        if ($status === 'active' || $status === 'inactive') {
            $query->where($this->qualifyColumn('is_active'), $status === 'active');
        }
    }
}
