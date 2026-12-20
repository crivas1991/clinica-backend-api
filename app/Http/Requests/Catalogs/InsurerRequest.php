<?php

namespace App\Http\Requests\Catalogs;

use App\Http\Requests\Catalogs\Concerns\CatalogRules;
use App\Models\Insurer;
use App\Rules\UniqueIgnoringCase;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create and update an insurer (catalogs.manage).
 */
class InsurerRequest extends FormRequest
{
    use CatalogRules;

    public function authorize(): bool
    {
        return $this->user()?->can('catalogs.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => self::cleanText($this->input('name')),
            'phone' => self::cleanText($this->input('phone')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Insurer|null $insurer */
        $insurer = $this->route('insurer');

        return [
            'name' => ['required', 'string', 'min:2', 'max:150', new UniqueIgnoringCase(
                'insurers', ignoreId: $insurer?->id, message: 'Ya existe una aseguradora con ese nombre.',
            )],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'is_active' => [$insurer ? 'required' : 'prohibited', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['phone.regex' => 'El teléfono solo puede tener números, espacios, guiones, paréntesis y +.'];
    }
}
