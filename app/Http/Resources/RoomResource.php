<?php

namespace App\Http\Resources;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Room
 */
class RoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'branch' => new BranchOptionResource($this->whenLoaded('branch')),
            'specialty' => $this->whenLoaded('specialty', fn () => $this->specialty
                ? ['id' => $this->specialty->id, 'name' => $this->specialty->name]
                : null),
            'icon' => $this->icon->value,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
