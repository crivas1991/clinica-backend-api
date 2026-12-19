<?php

namespace App\Http\Requests\Catalogs;

use App\Enums\RoomIcon;
use App\Http\Requests\Catalogs\Concerns\CatalogRules;
use App\Models\Room;
use App\Rules\UniqueIgnoringCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create and update a room (catalogs.manage). The name is unique within its branch.
 */
class RoomRequest extends FormRequest
{
    use CatalogRules;

    public function authorize(): bool
    {
        return $this->user()?->can('catalogs.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => self::cleanText($this->input('name'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Room|null $room */
        $room = $this->route('room');
        $branchId = $this->integer('branch_id');

        return [
            'branch_id' => ['required', 'integer', self::activeOrCurrent('branches', $room?->branch_id)],
            'name' => ['required', 'string', 'min:2', 'max:80', new UniqueIgnoringCase(
                'rooms', ignoreId: $room?->id, scope: ['branch_id' => $branchId], message: 'Ya existe una sala con ese nombre en la sucursal.',
            )],
            'specialty_id' => ['nullable', 'integer', self::activeOrCurrent('specialties', $room?->specialty_id)],
            'icon' => ['required', Rule::enum(RoomIcon::class)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'is_active' => [$room ? 'required' : 'prohibited', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.exists' => 'La sucursal no existe o está inactiva.',
            'specialty_id.exists' => 'La especialidad no existe o está inactiva.',
        ];
    }
}
