<?php

namespace App\Http\Requests\Clinical;

use App\Models\ClinicalRecord;
use App\Models\Doctor;
use App\Support\ClinicalAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Cuadro clínico" of a patient kept by one doctor: the doctor edits their own, the admin any.
 * Plain text only (no HTML editor): React shows it escaped.
 */
class UpdateClinicalRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $doctor = $this->route('doctor');

        return $doctor instanceof Doctor && $this->user() !== null && ClinicalAccess::canEdit($this->user(), $doctor);
    }

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (array_keys(ClinicalRecord::TEXT_LIMITS) as $field) {
            $value = $this->input($field);
            // Line breaks are kept (the procedures are a dated log); only the ends are trimmed.
            $clean[$field] = is_string($value) ? (trim(str_replace("\r\n", "\n", $value)) ?: null) : $value;
        }
        $this->merge($clean);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];
        foreach (ClinicalRecord::TEXT_LIMITS as $field => $max) {
            $rules[$field] = ['nullable', 'string', "max:{$max}"];
        }

        return [
            ...$rules,
            'next_visit_date' => ['nullable', 'date_format:Y-m-d'],
            // Branch where the cuadro clínico is opened (only used the first time).
            'branch_id' => ['nullable', 'integer', Rule::in($this->user()->accessibleBranches()->pluck('id')->all())],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function recordValues(): array
    {
        return collect($this->validated())->only([...array_keys(ClinicalRecord::TEXT_LIMITS), 'next_visit_date'])
            ->map(fn ($value) => $value === '' ? null : $value)
            ->all();
    }
}
