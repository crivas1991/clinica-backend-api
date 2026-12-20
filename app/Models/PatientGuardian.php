<?php

namespace App\Models;

use App\Enums\GuardianRelationship;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Mother, father or guardian of a minor patient. */
#[Fillable(['patient_id', 'relationship', 'full_name', 'document_number', 'email', 'home_phone', 'mobile_phone', 'work_phone'])]
class PatientGuardian extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['relationship' => GuardianRelationship::class];
    }
}
