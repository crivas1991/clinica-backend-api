<?php

namespace App\Http\Requests\Settings;

use App\Support\PatientFormSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Configuración → Pacientes (settings.manage): optional sections of the patient record and the
 * specialties shown as "Médicos de cabecera".
 */
class UpdatePatientSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];
        foreach (array_keys(PatientFormSettings::DEFAULTS) as $option) {
            $rules[$option] = ['required', 'boolean'];
        }

        return [
            ...$rules,
            'primary_care_specialty_ids' => ['present', 'array', 'max:50'],
            'primary_care_specialty_ids.*' => [
                'integer', 'distinct',
                Rule::exists('specialties', 'id')->where(fn (Builder $query) => $query->where('is_active', true)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['primary_care_specialty_ids.*.exists' => 'La especialidad no existe o está inactiva.'];
    }

    /**
     * @return array<string, bool>
     */
    public function options(): array
    {
        return collect($this->validated())->only(array_keys(PatientFormSettings::DEFAULTS))->map(fn ($value) => (bool) $value)->all();
    }

    /**
     * @return list<int>
     */
    public function primaryCareSpecialtyIds(): array
    {
        return array_map('intval', $this->validated('primary_care_specialty_ids'));
    }
}
