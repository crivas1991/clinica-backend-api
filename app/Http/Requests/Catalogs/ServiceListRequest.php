<?php

namespace App\Http\Requests\Catalogs;

/**
 * Service list filters: the common catalog ones plus the specialty.
 */
class ServiceListRequest extends CatalogListRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'specialty_id' => ['nullable', 'integer', 'min:1']];
    }
}
