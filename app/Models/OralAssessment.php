<?php

namespace App\Models;

use App\Enums\PeriodontalCondition;
use App\Enums\TartarLevel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Estado bucal general" (cuadro clínico) of a patient, one per doctor. */
#[Fillable(['patient_id', 'doctor_id', 'teeth_count', 'tartar_level', 'periodontal_condition', 'presumptive_diagnosis', 'treatment_plan', 'updated_by'])]
class OralAssessment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'teeth_count' => 'integer',
            'tartar_level' => TartarLevel::class,
            'periodontal_condition' => PeriodontalCondition::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
