<?php

namespace App\Http\Requests\Catalogs;

use App\Http\Requests\Catalogs\Concerns\CatalogRules;
use App\Models\Medication;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create a medication (catalogs.manage or a doctor's quick register, medications.create) and
 * update it (catalogs.manage: the admin corrects or deactivates what doctors register).
 */
class MedicationRequest extends FormRequest
{
    use CatalogRules;

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $this->route('medication') ? $user->can('catalogs.manage') : ($user->can('catalogs.manage') || $user->can('medications.create'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => self::cleanText($this->input('name')),
            'presentation' => self::cleanText($this->input('presentation')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Medication|null $medication */
        $medication = $this->route('medication');

        return [
            'name' => ['required', 'string', 'min:2', 'max:150', function (string $attribute, mixed $value, Closure $fail) use ($medication) {
                if (! is_string($value)) {
                    return;
                }
                $presentation = $this->input('presentation');
                $exists = Medication::query()
                    ->whereRaw('lower(name) = ?', [mb_strtolower($value)])
                    ->whereRaw("lower(coalesce(presentation, '')) = ?", [mb_strtolower(is_string($presentation) ? $presentation : '')])
                    ->when($medication, fn ($query) => $query->whereKeyNot($medication->id))
                    ->exists();
                if ($exists) {
                    $fail('Ese medicamento ya existe con esa presentación.');
                }
            }],
            'presentation' => ['nullable', 'string', 'max:100'],
            'is_active' => [$medication ? 'required' : 'prohibited', 'boolean'],
        ];
    }
}
