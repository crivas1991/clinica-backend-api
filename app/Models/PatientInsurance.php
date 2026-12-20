<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Health insurance of a patient (optional, one per patient). */
#[Fillable(['patient_id', 'insurer_id', 'policy_number', 'card_number', 'policyholder'])]
class PatientInsurance extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'patient_id';

    /**
     * @return BelongsTo<Insurer, $this>
     */
    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }
}
