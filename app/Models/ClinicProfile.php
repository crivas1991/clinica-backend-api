<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Datos de la clínica (the company). A single row. */
#[Fillable(['trade_name', 'legal_name', 'nit', 'phone', 'email', 'address', 'updated_by'])]
class ClinicProfile extends Model
{
    protected $table = 'clinic_profile';

    public const FIELDS = ['trade_name', 'legal_name', 'nit', 'phone', 'email', 'address'];

    /** The row, or an unsaved default while the admin has not filled it in. */
    public static function current(): self
    {
        return self::query()->orderBy('id')->first() ?? new self(['trade_name' => config('app.name')]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
