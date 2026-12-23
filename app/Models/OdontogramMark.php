<?php

namespace App\Models;

use App\Enums\OdontogramMarkType;
use App\Enums\OdontogramStatus;
use App\Enums\ToothSurface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** A mark of a doctor's odontogram of a patient. Never deleted: erased or replaced marks get removed_at. */
#[Fillable(['patient_id', 'doctor_id', 'tooth', 'surface', 'type', 'status', 'note', 'created_by', 'created_at', 'removed_at', 'removed_by'])]
class OdontogramMark extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tooth' => 'integer',
            'surface' => ToothSurface::class,
            'type' => OdontogramMarkType::class,
            'status' => OdontogramStatus::class,
            'created_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    /** Position of the mark on the tooth: a surface or the whole tooth. */
    public function slot(): string
    {
        return $this->tooth.':'.($this->surface->value ?? 'whole');
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    /**
     * Marks as they were at the end of a moment.
     *
     * @param  Builder<static>  $query
     */
    public function scopeAsOf(Builder $query, Carbon $moment): void
    {
        $query->where('created_at', '<=', $moment)
            ->where(fn (Builder $query) => $query->whereNull('removed_at')->orWhere('removed_at', '>', $moment));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
