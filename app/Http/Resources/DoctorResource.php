<?php

namespace App\Http\Resources;

use App\Models\Doctor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full doctor for the catalogs screen.
 *
 * @mixin Doctor
 */
class DoctorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'type' => $this->type->value,
            'specialty' => $this->whenLoaded('specialty', fn () => $this->specialty
                ? ['id' => $this->specialty->id, 'name' => $this->specialty->name]
                : null),
            'license_number' => $this->license_number,
            'phone' => $this->phone,
            'email' => $this->email,
            'branches' => BranchOptionResource::collection($this->whenLoaded('branches')),
            'user' => $this->whenLoaded('user', fn () => $this->user
                ? ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email]
                : null),
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
