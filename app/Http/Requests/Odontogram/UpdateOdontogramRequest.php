<?php

namespace App\Http\Requests\Odontogram;

use App\Enums\OdontogramMarkType;
use App\Enums\OdontogramStatus;
use App\Enums\PeriodontalCondition;
use App\Enums\TartarLevel;
use App\Enums\ToothSurface;
use App\Models\Doctor;
use App\Models\User;
use App\Support\Teeth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Saves a doctor's odontogram of a patient: the marks it must have now and the "Estado bucal
 * general". A doctor edits only their own; the admin edits any (and it goes to the bitácora).
 */
class UpdateOdontogramRequest extends FormRequest
{
    public function authorize(): bool
    {
        $doctor = $this->route('doctor');

        return $doctor instanceof Doctor && $this->user() !== null && self::canEdit($this->user(), $doctor);
    }

    public static function canEdit(User $user, Doctor $doctor): bool
    {
        return $user->can('odontogram.manage_any')
            || ($user->can('odontogram.manage') && $user->doctor?->id === $doctor->id);
    }

    protected function prepareForValidation(): void
    {
        $marks = $this->input('marks');
        if (is_array($marks)) {
            $marks = array_map(fn ($mark) => is_array($mark) && is_string($mark['note'] ?? null)
                ? [...$mark, 'note' => preg_replace('/\s+/u', ' ', trim($mark['note'])) ?: null]
                : $mark, $marks);
        }

        $assessment = $this->input('assessment');
        if (is_array($assessment)) {
            foreach (['presumptive_diagnosis', 'treatment_plan'] as $field) {
                if (is_string($assessment[$field] ?? null)) {
                    $assessment[$field] = trim($assessment[$field]) ?: null;
                }
            }
        }

        $this->merge(['marks' => $marks, 'assessment' => $assessment]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 52 teeth × (5 surfaces + whole tooth) at most.
            'marks' => ['present', 'array', 'max:312'],
            'marks.*' => ['array:tooth,surface,type,status,note'],
            'marks.*.tooth' => ['required', 'integer', Rule::in(Teeth::all())],
            'marks.*.surface' => ['nullable', Rule::enum(ToothSurface::class)],
            'marks.*.type' => ['required', Rule::enum(OdontogramMarkType::class)],
            'marks.*.status' => ['required', Rule::enum(OdontogramStatus::class)],
            'marks.*.note' => ['nullable', 'string', 'max:255'],

            'assessment' => ['present', 'nullable', 'array:teeth_count,tartar_level,periodontal_condition,presumptive_diagnosis,treatment_plan'],
            'assessment.teeth_count' => ['nullable', 'integer', 'min:0', 'max:52'],
            'assessment.tartar_level' => ['nullable', Rule::enum(TartarLevel::class)],
            'assessment.periodontal_condition' => ['nullable', Rule::enum(PeriodontalCondition::class)],
            'assessment.presumptive_diagnosis' => ['nullable', 'string', 'max:1000'],
            'assessment.treatment_plan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * "Arreglo" goes on a surface; the other types mark the whole tooth. One mark per position.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $slots = [];
            foreach ($this->input('marks', []) as $index => $mark) {
                $perSurface = OdontogramMarkType::from($mark['type'])->isPerSurface();
                $surface = $mark['surface'] ?? null;

                if ($perSurface && $surface === null) {
                    $validator->errors()->add("marks.{$index}.surface", "Diente {$mark['tooth']}: un arreglo va en una cara del diente.");
                } elseif (! $perSurface && $surface !== null) {
                    $validator->errors()->add("marks.{$index}.surface", "Diente {$mark['tooth']}: esta marca es del diente completo.");
                }

                $slot = $mark['tooth'].':'.($surface ?? 'whole');
                if (isset($slots[$slot])) {
                    $validator->errors()->add("marks.{$index}.tooth", "Diente {$mark['tooth']}: hay dos marcas en la misma posición.");
                }
                $slots[$slot] = true;
            }
        }];
    }

    /**
     * Wanted marks keyed by position ("36:occlusal", "18:whole").
     *
     * @return array<string, array{tooth: int, surface: ?string, type: string, status: string, note: ?string}>
     */
    public function marks(): array
    {
        $marks = [];
        foreach ($this->validated('marks') as $mark) {
            $surface = $mark['surface'] ?? null;
            $marks[$mark['tooth'].':'.($surface ?? 'whole')] = [
                'tooth' => (int) $mark['tooth'],
                'surface' => $surface,
                'type' => $mark['type'],
                'status' => $mark['status'],
                'note' => $mark['note'] ?? null,
            ];
        }

        return $marks;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function assessment(): ?array
    {
        return $this->validated('assessment');
    }
}
