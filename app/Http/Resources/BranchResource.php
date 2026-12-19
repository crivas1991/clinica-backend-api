<?php

namespace App\Http\Resources;

use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full branch for the catalogs screen.
 *
 * @mixin Branch
 */
class BranchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'address' => $this->address,
            'phone' => $this->phone,
            'is_active' => $this->is_active,
            'district' => $this->whenLoaded('district', fn () => [
                'id' => $this->district->id,
                'name' => $this->district->name,
                'municipality' => $this->district->municipality,
                'department' => [
                    'id' => $this->district->department->id,
                    'name' => $this->district->department->name,
                ],
            ]),
            'users_count' => $this->whenCounted('users'),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
