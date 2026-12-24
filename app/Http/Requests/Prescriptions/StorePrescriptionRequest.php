<?php

namespace App\Http\Requests\Prescriptions;

use App\Enums\AdministrationRoute;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** New receta: only a doctor, for themself (decision 22-12-2026). */
class StorePrescriptionRequest extends FormRequest
{
    public const MAX_ITEMS = 20;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('prescriptions.manage') && $user->doctor !== null;
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (is_array($items)) {
            $items = array_map(function ($item) {
                if (is_array($item) && is_string($item['indications'] ?? null)) {
                    $item['indications'] = trim(str_replace("\r\n", "\n", $item['indications']));
                }

                return $item;
            }, $items);
            $this->merge(['items' => $items]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'branch_id' => ['nullable', 'integer', Rule::in($user->accessibleBranches()->pluck('id')->all())],
            'next_visit_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.medication_id' => ['required', 'integer', 'distinct', Rule::exists('medications', 'id')->where('is_active', true)],
            'items.*.route' => ['required', Rule::enum(AdministrationRoute::class)],
            'items.*.indications' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Agregue al menos un medicamento.',
            'items.min' => 'Agregue al menos un medicamento.',
            'items.*.medication_id.exists' => 'El medicamento no existe o está inactivo.',
            'items.*.medication_id.distinct' => 'El medicamento está repetido.',
            'items.*.indications.required' => 'Escriba las indicaciones.',
            'next_visit_date.after_or_equal' => 'La próxima cita no puede ser en el pasado.',
        ];
    }
}
