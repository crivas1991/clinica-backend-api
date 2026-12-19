<?php

namespace App\Http\Requests\Catalogs;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create and update a branch (catalogs.manage). On update `is_active` is required.
 */
class BranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalogs.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn ($value) => is_string($value) ? (preg_replace('/\s+/u', ' ', trim($value)) ?: null) : $value;

        $this->merge([
            'code' => is_string($this->input('code')) ? mb_strtoupper(trim($this->input('code'))) : $this->input('code'),
            'name' => $clean($this->input('name')),
            'address' => $clean($this->input('address')),
            'phone' => $clean($this->input('phone')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Branch|null $branch */
        $branch = $this->route('branch');

        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique('branches', 'code')->ignore($branch)],
            'name' => ['required', 'string', 'min:3', 'max:150', Rule::unique('branches', 'name')->ignore($branch)],
            'address' => ['nullable', 'string', 'max:255'],
            'district_id' => ['required', 'integer', Rule::exists('districts', 'id')],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'is_active' => [$branch ? 'required' : 'prohibited', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'El código solo puede tener letras, números y guiones (sin espacios).',
            'phone.regex' => 'El teléfono solo puede tener números, espacios, guiones, paréntesis y +.',
        ];
    }
}
