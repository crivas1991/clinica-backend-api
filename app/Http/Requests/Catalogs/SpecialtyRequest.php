<?php

namespace App\Http\Requests\Catalogs;

use App\Models\Specialty;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create and update a specialty (catalogs.manage). On update `is_active` is required.
 */
class SpecialtyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalogs.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Specialty|null $specialty */
        $specialty = $this->route('specialty');

        return [
            // Unique ignoring case: "Pediatría" and "pediatría" are the same specialty.
            'name' => ['required', 'string', 'min:3', 'max:100', function (string $attribute, mixed $value, \Closure $fail) use ($specialty) {
                $exists = Specialty::query()
                    ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                    ->when($specialty, fn ($query) => $query->whereKeyNot($specialty->id))
                    ->exists();
                if ($exists) {
                    $fail('Ya existe una especialidad con ese nombre.');
                }
            }],
            'is_primary_care' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'is_active' => [$specialty ? 'required' : 'prohibited', 'boolean'],
        ];
    }
}
