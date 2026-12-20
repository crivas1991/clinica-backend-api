<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Primary care doctor of a patient for one specialty (composite key patient + specialty). */
#[Fillable(['patient_id', 'specialty_id', 'doctor_id'])]
class PatientPrimaryDoctor extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;

    /**
     * @return BelongsTo<Specialty, $this>
     */
    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }
}
