<?php

namespace App\Http\Requests\Clinical;

use App\Enums\MedicalCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** "Antecedentes" of a patient: shared by every doctor; doctors and admin edit them. */
class UpdateMedicalBackgroundRequest extends FormRequest
{
    public const NOTES_MAX = 2000;

    public function authorize(): bool
    {
        return $this->user()?->can('medical_background.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $notes = $this->input('notes');
        if (is_string($notes)) {
            $notes = trim(str_replace("\r\n", "\n", $notes)) ?: null;
        }
        $this->merge(['notes' => $notes]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'conditions' => ['present', 'array', 'max:'.count(MedicalCondition::cases())],
            'conditions.*' => ['string', 'distinct', Rule::enum(MedicalCondition::class)],
            'notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX],
        ];
    }

    /**
     * Conditions in the catalog order.
     *
     * @return list<string>
     */
    public function conditions(): array
    {
        $chosen = $this->validated('conditions');

        return array_values(array_filter(
            array_map(fn (MedicalCondition $condition) => $condition->value, MedicalCondition::cases()),
            fn (string $value) => in_array($value, $chosen, true),
        ));
    }
}
