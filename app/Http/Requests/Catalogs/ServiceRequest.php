<?php

namespace App\Http\Requests\Catalogs;

use App\Http\Requests\Catalogs\Concerns\CatalogRules;
use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create and update a service (catalogs.manage). On update `is_active` is required. The code is
 * automatic (database sequence) and is not accepted from the client.
 */
class ServiceRequest extends FormRequest
{
    use CatalogRules;

    public function authorize(): bool
    {
        return $this->user()?->can('catalogs.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $description = $this->input('description');

        $this->merge([
            'name' => self::cleanText($this->input('name')),
            // Keeps line breaks; only trims.
            'description' => is_string($description) ? (trim($description) ?: null) : $description,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Service|null $service */
        $service = $this->route('service');

        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'specialty_id' => ['nullable', 'integer', self::activeOrCurrent('specialties', $service?->specialty_id)],
            'description' => ['nullable', 'string', 'max:1000'],
            // USD, up to 2 decimals.
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'is_active' => [$service ? 'required' : 'prohibited', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'specialty_id.exists' => 'La especialidad no existe o está inactiva.',
            'price.decimal' => 'El precio puede tener como máximo 2 decimales.',
        ];
    }
}
