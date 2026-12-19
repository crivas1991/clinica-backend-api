<?php

namespace App\Http\Requests\Catalogs;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Quick creation of a referring (external) doctor from the "+" button of "Referido por" in the
 * patient form. Only name and phone, so reception may use it while registering a patient.
 */
class StoreExternalDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('doctors.refer') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn ($value) => is_string($value) ? (preg_replace('/\s+/u', ' ', trim($value)) ?: null) : $value;

        $this->merge([
            'first_name' => $clean($this->input('first_name')),
            'last_name' => $clean($this->input('last_name')),
            'phone' => $clean($this->input('phone')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'min:2', 'max:100'],
            'last_name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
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
