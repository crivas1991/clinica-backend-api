<?php

namespace App\Models;

use App\Models\Concerns\IsCatalog;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * `code` is assigned by the database (sequence from 1000) and is never mass assigned.
 */
#[Fillable(['name', 'specialty_id', 'description', 'price', 'duration_minutes', 'is_active'])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, IsCatalog;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'duration_minutes' => 'integer',
        ];
    }

    /**
     * @return list<string>
     */
    protected function searchableColumns(): array
    {
        return ['code', 'name'];
    }

    /**
     * Services that can be charged for a specialty: those of that specialty plus the general ones
     * (without specialty).
     *
     * @param  Builder<static>  $query
     */
    public function scopeForSpecialty(Builder $query, ?int $specialtyId): void
    {
        if ($specialtyId) {
            $query->where(fn (Builder $query) => $query->where('specialty_id', $specialtyId)->orWhereNull('specialty_id'));
        }
    }

    /**
     * @return BelongsTo<Specialty, $this>
     */
    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }
}
