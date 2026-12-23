<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Antecedentes" of a patient, shared by every doctor. */
#[Fillable(['patient_id', 'conditions', 'notes', 'updated_by'])]
class MedicalBackground extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'patient_id';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['conditions' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
