<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Cuadro clínico" of a patient kept by one doctor (one per patient and doctor). */
#[Fillable([
    'patient_id', 'doctor_id', 'branch_id', 'consultation_reason', 'anamnesis', 'next_visit_date',
    'planned_procedures', 'additional_service', 'created_by', 'updated_by',
])]
class ClinicalRecord extends Model
{
    /** Editable fields and their maximum length (decision 22-12-2026). */
    public const TEXT_LIMITS = [
        'consultation_reason' => 1000,
        'anamnesis' => 5000,
        'planned_procedures' => 20000,
        'additional_service' => 2000,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['next_visit_date' => 'date:Y-m-d'];
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
