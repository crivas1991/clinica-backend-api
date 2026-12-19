<?php

namespace App\Http\Requests\Catalogs;

use App\Enums\DoctorType;
use App\Enums\RoleName;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create and update a doctor (catalogs.manage).
 *
 * - Internal doctors (work at the clinic): specialty and at least one branch are required; they
 *   may be linked to a user with the "medico" role.
 * - External doctors (only refer patients): specialty optional, no branches and no user.
 */
class DoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalogs.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn ($value) => is_string($value) ? (preg_replace('/\s+/u', ' ', trim($value)) ?: null) : $value;

        $this->merge([
            'first_name' => $clean($this->input('first_name')),
            'last_name' => $clean($this->input('last_name')),
            'license_number' => is_string($this->input('license_number')) ? (mb_strtoupper(trim($this->input('license_number'))) ?: null) : $this->input('license_number'),
            'phone' => $clean($this->input('phone')),
            'email' => is_string($this->input('email')) ? (mb_strtolower(trim($this->input('email'))) ?: null) : $this->input('email'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Doctor|null $doctor */
        $doctor = $this->route('doctor');
        $isInternal = $this->input('type') === DoctorType::Internal->value;

        return [
            'first_name' => ['required', 'string', 'min:2', 'max:100'],
            'last_name' => ['required', 'string', 'min:2', 'max:100'],
            'type' => ['required', Rule::enum(DoctorType::class)],
            // Active specialty, or the one the doctor already has (it may have been deactivated since).
            'specialty_id' => [
                Rule::requiredIf($isInternal), 'nullable', 'integer',
                Rule::exists('specialties', 'id')->where(fn (Builder $query) => $query
                    ->where('is_active', true)
                    ->when($doctor?->specialty_id, fn (Builder $query, int $current) => $query->orWhere('id', $current))),
            ],
            'license_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9-]+$/', Rule::unique('doctors', 'license_number')->ignore($doctor)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'email' => ['nullable', 'string', 'max:255', 'email:rfc'],
            'branch_ids' => [Rule::requiredIf($isInternal), Rule::prohibitedIf(! $isInternal && $this->filled('branch_ids')), 'array', 'max:50'],
            'branch_ids.*' => ['integer', 'distinct', Rule::exists('branches', 'id')->where('is_active', true)],
            'user_id' => [
                Rule::prohibitedIf(! $isInternal && $this->filled('user_id')), 'nullable', 'integer',
                Rule::unique('doctors', 'user_id')->ignore($doctor),
                function (string $attribute, mixed $value, \Closure $fail) {
                    $isDoctorUser = User::query()->whereKey($value)->role(RoleName::Medico->value)->exists();
                    if (! $isDoctorUser) {
                        $fail('El usuario debe existir y tener el rol Médico.');
                    }
                },
            ],
            'is_active' => [$doctor ? 'required' : 'prohibited', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'specialty_id.required' => 'Elija la especialidad del médico interno.',
            'specialty_id.exists' => 'La especialidad no existe o está inactiva.',
            'branch_ids.required' => 'Elija al menos una sucursal donde atiende.',
            'branch_ids.prohibited' => 'Un médico externo no tiene sucursales.',
            'user_id.prohibited' => 'Un médico externo no tiene usuario en el sistema.',
            'user_id.unique' => 'Ese usuario ya está vinculado a otro médico.',
            'license_number.regex' => 'El número de junta solo puede tener letras, números y guiones.',
            'phone.regex' => 'El teléfono solo puede tener números, espacios, guiones, paréntesis y +.',
        ];
    }

    /**
     * Doctor columns (without branches).
     *
     * @return array<string, mixed>
     */
    public function doctorData(): array
    {
        $data = collect($this->validated())->except('branch_ids')->all();

        if ($data['type'] === DoctorType::External->value) {
            $data['user_id'] = null;
        }

        return $data;
    }

    /**
     * @return list<int>
     */
    public function branchIds(): array
    {
        return $this->input('type') === DoctorType::Internal->value
            ? array_map('intval', $this->validated('branch_ids', []))
            : [];
    }
}
