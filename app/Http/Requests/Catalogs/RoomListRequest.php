<?php

namespace App\Http\Requests\Catalogs;

/**
 * Room list filters: the common catalog ones plus the branch.
 */
class RoomListRequest extends CatalogListRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'branch_id' => ['nullable', 'integer', 'min:1']];
    }
}
