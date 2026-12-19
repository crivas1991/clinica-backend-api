<?php

namespace App\Http\Requests\Catalogs;

use App\Enums\DoctorType;
use Illuminate\Validation\Rule;

/**
 * Doctor list filters: the common catalog ones plus type, specialty and branch.
 */
class DoctorListRequest extends CatalogListRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'type' => ['nullable', Rule::enum(DoctorType::class)],
            'specialty_id' => ['nullable', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
