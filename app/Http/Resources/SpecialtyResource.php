<?php

namespace App\Http\Resources;

use App\Models\Specialty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Specialty
 */
class SpecialtyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_primary_care' => $this->is_primary_care,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'doctors_count' => $this->whenCounted('doctors'),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
