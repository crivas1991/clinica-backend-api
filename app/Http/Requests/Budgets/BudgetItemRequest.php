<?php

namespace App\Http\Requests\Budgets;

use App\Models\Budget;
use App\Models\BudgetItem;
use App\Support\ClinicalAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A budget line: a catalog service, quantity, description and the price typed by the doctor
 * (decision 22-12-2026: the catalog only provides the list of services, not the price).
 */
class BudgetItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $budget = $this->route('budget');

        return $budget instanceof Budget && $this->user() !== null && ClinicalAccess::canEdit($this->user(), $budget->doctor);
    }

    protected function prepareForValidation(): void
    {
        $description = $this->input('description');
        if (is_string($description)) {
            $description = preg_replace('/\s+/u', ' ', trim($description)) ?: null;
        }
        $this->merge(['description' => $description]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $item = $this->route('item');
        $currentService = $item instanceof BudgetItem ? $item->service_id : null;

        return [
            'service_id' => [
                'required', 'integer',
                // Active services, or the one the line already has.
                Rule::exists('services', 'id')->where(fn (Builder $query) => $query->where('is_active', true)->when($currentService, fn ($q) => $q->orWhere('id', $currentService))),
            ],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'description' => ['nullable', 'string', 'max:500'],
            'unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999.99'],
            'performed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['service_id.exists' => 'El servicio no existe o está inactivo.'];
    }
}
