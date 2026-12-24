<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/** Configuración → Datos de la clínica (settings.manage, admin). */
class UpdateClinicProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn (mixed $value) => is_string($value) ? (preg_replace('/\s+/u', ' ', trim($value)) ?: null) : $value;
        $this->merge([
            'trade_name' => $clean($this->input('trade_name')),
            'legal_name' => $clean($this->input('legal_name')),
            'nit' => $clean($this->input('nit')),
            'phone' => $clean($this->input('phone')),
            'email' => is_string($this->input('email')) ? (mb_strtolower(trim($this->input('email'))) ?: null) : $this->input('email'),
            'address' => $clean($this->input('address')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'trade_name' => ['required', 'string', 'min:2', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'nit' => ['nullable', 'string', 'max:20', 'regex:/^[0-9-]+$/'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'email' => ['nullable', 'string', 'max:150', 'email:rfc'],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nit.regex' => 'El NIT solo puede tener números y guiones.',
            'phone.regex' => 'El teléfono solo puede tener números, espacios, guiones, paréntesis y +.',
        ];
    }
}
