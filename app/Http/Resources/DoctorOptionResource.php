<?php

namespace App\Http\Resources;

use App\Models\Doctor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Short doctor representation for selects (referred by, primary care doctors).
 *
 * @mixin Doctor
 */
class DoctorOptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'type' => $this->type->value,
            'specialty_id' => $this->specialty_id,
        ];
    }
}
