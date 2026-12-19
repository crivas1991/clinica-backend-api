<?php

namespace App\Http\Requests\Catalogs;

use App\Http\Requests\Catalogs\Concerns\CatalogRules;
use App\Models\VisitReason;
use App\Rules\UniqueIgnoringCase;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create and update a visit reason (catalogs.manage). Stored in upper case, like the current
 * system shows them (CONSULTA).
 */
class VisitReasonRequest extends FormRequest
{
    use CatalogRules;

    public function authorize(): bool
    {
        return $this->user()?->can('catalogs.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $name = self::cleanText($this->input('name'));
        $this->merge(['name' => is_string($name) ? mb_strtoupper($name) : $name]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var VisitReason|null $reason */
        $reason = $this->route('visit_reason');

        return [
            'name' => ['required', 'string', 'min:3', 'max:60', new UniqueIgnoringCase(
                'visit_reasons', ignoreId: $reason?->id, message: 'Ya existe una razón de uso con ese nombre.',
            )],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'is_active' => [$reason ? 'required' : 'prohibited', 'boolean'],
        ];
    }
}
