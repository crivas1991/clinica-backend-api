<?php

namespace App\Http\Resources;

use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Short patient row for the search table.
 *
 * @mixin Patient
 */
class PatientListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'record_number' => $this->record_number,
            'full_name' => $this->full_name,
            'birth_date' => $this->birth_date->format('Y-m-d'),
            'age' => $this->age,
            'sex' => $this->sex->value,
            'document_type_code' => $this->documentType?->code,
            'document_number' => $this->document_number,
            'mobile_phone' => $this->mobile_phone,
            'registered_branch' => $this->registeredBranch?->name,
        ];
    }
}
