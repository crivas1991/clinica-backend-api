<?php

namespace App\Http\Requests\Patients;

use App\Enums\DoctorType;
use App\Enums\GuardianRelationship;
use App\Enums\Sex;
use App\Http\Requests\Catalogs\Concerns\CatalogRules;
use App\Models\Doctor;
use App\Models\DocumentType;
use App\Models\Patient;
use App\Models\ReferralSource;
use App\Support\PatientFormSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Register and edit a patient record (patients.manage), with all its sections in one body:
 * personal data, primary care doctors, guardians (minors only), billing, insurance and
 * "¿Cómo se enteró?".
 *
 * Sections disabled in Configuración → Pacientes are excluded: not validated, not required and
 * their stored data is left untouched.
 *
 * Minors (decision 19-12-2026): the document is optional, and at least one guardian (mother,
 * father or guardian) with name, document and a phone is required. Adults: document required,
 * no guardians.
 */
class PatientRequest extends FormRequest
{
    use CatalogRules;

    private const PHONE = 'regex:/^[0-9+\-\s()]+$/';

    private const DOCUMENT = 'regex:/^[A-Z0-9-]+$/';

    private const PHONE_MESSAGE = 'El teléfono solo puede tener números, espacios, guiones, paréntesis y +.';

    private const PHONE_FIELDS = ['home_phone', 'mobile_phone', 'work_phone'];

    public function authorize(): bool
    {
        return $this->user()?->can('patients.manage') ?? false;
    }

    private function patient(): ?Patient
    {
        $patient = $this->route('patient');

        return $patient instanceof Patient ? $patient : null;
    }

    protected function prepareForValidation(): void
    {
        $text = fn ($value) => self::cleanText($value);
        // Patient names are stored in capitals (decision 22-12-2026), accents and ñ included.
        $upper = fn ($value) => is_string($clean = $text($value)) ? mb_strtoupper($clean, 'UTF-8') : $clean;
        $email = fn ($value) => is_string($value) ? (mb_strtolower(trim($value)) ?: null) : $value;
        $document = fn ($value) => is_string($value) ? Patient::normalizeDocument($value) : $value;

        $guardians = $this->input('guardians');
        if (is_array($guardians)) {
            $guardians = array_map(fn ($guardian) => is_array($guardian) ? [
                ...$guardian,
                'full_name' => $text($guardian['full_name'] ?? null),
                'document_number' => self::formatDui($document($guardian['document_number'] ?? null)),
                'email' => $email($guardian['email'] ?? null),
                ...collect(self::PHONE_FIELDS)->mapWithKeys(fn ($field) => [$field => $text($guardian[$field] ?? null)])->all(),
            ] : $guardian, $guardians);
        }

        $section = function (string $key, array $fields) use ($text) {
            $value = $this->input($key);
            if (! is_array($value)) {
                return $value;
            }
            foreach ($fields as $field) {
                $value[$field] = $text($value[$field] ?? null);
            }

            return $value;
        };

        $this->merge([
            'first_name' => $upper($this->input('first_name')),
            'last_name' => $upper($this->input('last_name')),
            'address' => $text($this->input('address')),
            'document_number' => $this->documentNumber($document($this->input('document_number'))),
            'email' => $email($this->input('email')),
            'home_phone' => $text($this->input('home_phone')),
            'mobile_phone' => $text($this->input('mobile_phone')),
            'work_phone' => $text($this->input('work_phone')),
            'referral_source_detail' => $text($this->input('referral_source_detail')),
            'guardians' => $guardians,
            'billing' => $this->formatNit($section('billing', ['nit', 'nrc', 'business_name', 'economic_activity', 'address'])),
            'insurance' => $section('insurance', ['policy_number', 'card_number', 'policyholder']),
        ]);
    }

    /** The patient's number with the separators of its document type ("012345678" → "01234567-8"). */
    private function documentNumber(mixed $number): mixed
    {
        $typeId = $this->input('document_type_id');
        if (! is_string($number) || ! is_numeric($typeId)) {
            return $number;
        }

        return DocumentType::query()->find((int) $typeId)?->normalize($number) ?? $number;
    }

    /** Guardians usually give a DUI: 9 digits typed without hyphen get it ("01234567-8"). */
    private static function formatDui(mixed $number): mixed
    {
        return is_string($number) && preg_match('/^\d{9}$/', $number) ? substr($number, 0, 8).'-'.substr($number, 8) : $number;
    }

    /** NIT typed as 14 digits → 0614-010190-101-1; as 9 digits (a DUI) → 01234567-8. */
    private static function formatNit(mixed $billing): mixed
    {
        $nit = is_array($billing) ? ($billing['nit'] ?? null) : null;
        if (! is_string($nit)) {
            return $billing;
        }

        $nit = preg_replace('/\s+/u', '', $nit);
        $billing['nit'] = match (true) {
            (bool) preg_match('/^\d{14}$/', $nit) => substr($nit, 0, 4).'-'.substr($nit, 4, 6).'-'.substr($nit, 10, 3).'-'.substr($nit, 13),
            (bool) preg_match('/^\d{9}$/', $nit) => self::formatDui($nit),
            default => $nit,
        };

        return $billing;
    }

    /** Whether the birth date sent makes the patient a minor (null when the date is not valid). */
    private function isMinor(): ?bool
    {
        $date = $this->input('birth_date');
        if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
            return null;
        }

        return Patient::isMinorBirthDate($date);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $patient = $this->patient();
        $isAdult = $this->isMinor() === false;
        $isMinor = $this->isMinor() === true;
        $currentSources = $patient?->referralSources()->pluck('referral_sources.id')->all() ?? [];

        return $this->withoutDisabledSections([
            'first_name' => ['required', 'string', 'min:2', 'max:100'],
            'last_name' => ['required', 'string', 'min:2', 'max:100'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'sex' => ['required', Rule::enum(Sex::class)],
            'referred_by_doctor_id' => ['nullable', 'integer', self::activeOrCurrent('doctors', $patient?->referred_by_doctor_id)],
            'district_id' => ['nullable', 'integer', Rule::exists('districts', 'id')],
            'address' => ['nullable', 'string', 'max:255'],

            'document_type_id' => [
                Rule::requiredIf($isAdult || $this->filled('document_number')), 'nullable', 'integer',
                self::activeOrCurrent('document_types', $patient?->document_type_id),
            ],
            'document_number' => [Rule::requiredIf($isAdult || $this->filled('document_type_id')), 'nullable', 'string', 'max:30', self::DOCUMENT],

            'email' => ['nullable', 'string', 'max:255', 'email:rfc'],
            'home_phone' => ['nullable', 'string', 'max:20', self::PHONE],
            'mobile_phone' => ['nullable', 'string', 'max:20', self::PHONE],
            'work_phone' => ['nullable', 'string', 'max:20', self::PHONE],

            // Where the record is opened: one of the branches the user works in. Fixed afterwards.
            'registered_branch_id' => $patient
                ? ['prohibited']
                : ['required', 'integer', Rule::in($this->user()->accessibleBranches()->pluck('id')->all())],

            'primary_doctors' => ['present', 'array', 'max:20'],
            'primary_doctors.*' => ['array:specialty_id,doctor_id'],
            'primary_doctors.*.specialty_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('specialties', 'id')->where(fn (Builder $query) => $query->where('is_primary_care', true)),
            ],
            'primary_doctors.*.doctor_id' => ['required', 'integer'],

            'guardians' => [
                Rule::requiredIf($isMinor),
                Rule::prohibitedIf($isAdult && ! empty($this->input('guardians'))),
                'nullable', 'array', 'max:3',
            ],
            'guardians.*' => ['array:relationship,full_name,document_number,email,home_phone,mobile_phone,work_phone'],
            'guardians.*.relationship' => ['required', 'distinct', Rule::enum(GuardianRelationship::class)],
            'guardians.*.full_name' => ['required', 'string', 'min:3', 'max:200'],
            'guardians.*.document_number' => ['required', 'string', 'max:30', self::DOCUMENT],
            'guardians.*.email' => ['nullable', 'string', 'max:255', 'email:rfc'],
            'guardians.*.home_phone' => ['nullable', 'string', 'max:20', self::PHONE],
            'guardians.*.mobile_phone' => ['nullable', 'string', 'max:20', self::PHONE],
            'guardians.*.work_phone' => ['nullable', 'string', 'max:20', self::PHONE],

            'billing' => ['nullable', 'array:nit,nrc,business_name,economic_activity,address'],
            // NIT: 14 digits (0614-010190-101-1) or the DUI of a natural person (01234567-8).
            'billing.nit' => ['nullable', 'string', 'max:17', 'regex:/^(\d{4}-?\d{6}-?\d{3}-?\d|\d{8}-?\d)$/'],
            'billing.nrc' => ['nullable', 'string', 'max:10', 'regex:/^\d{1,8}-?\d$/'],
            'billing.business_name' => ['nullable', 'string', 'max:200'],
            'billing.economic_activity' => ['nullable', 'string', 'max:200'],
            'billing.address' => ['nullable', 'string', 'max:255'],

            // null = no health insurance.
            'insurance' => ['nullable', 'array:insurer_id,policy_number,card_number,policyholder'],
            'insurance.insurer_id' => ['required_with:insurance', 'integer', self::activeOrCurrent('insurers', $patient?->insurance?->insurer_id)],
            'insurance.policy_number' => ['nullable', 'string', 'max:50'],
            'insurance.card_number' => ['nullable', 'string', 'max:50'],
            'insurance.policyholder' => ['nullable', 'string', 'max:200'],

            'referral_source_ids' => ['present', 'array', 'max:20'],
            'referral_source_ids.*' => [
                'integer', 'distinct',
                Rule::exists('referral_sources', 'id')->where(fn (Builder $query) => $query
                    ->where('is_active', true)
                    ->when($currentSources, fn (Builder $query) => $query->orWhereIn('id', $currentSources))),
            ],
            'referral_source_detail' => ['nullable', 'string', 'max:150'],
        ]);
    }

    /** Disabled options (Configuración → Pacientes): the fields of each one, by rule key prefix. */
    private const OPTION_FIELDS = [
        'referred_by' => ['referred_by_doctor_id'],
        'work_phone' => ['work_phone', 'guardians.*.work_phone'],
        'primary_doctors' => ['primary_doctors'],
        'insurance' => ['insurance'],
        'billing' => ['billing'],
        'referral_sources' => ['referral_source_ids', 'referral_source_detail'],
    ];

    public function sectionEnabled(string $option): bool
    {
        return PatientFormSettings::enabled($option);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function withoutDisabledSections(array $rules): array
    {
        foreach (self::OPTION_FIELDS as $option => $prefixes) {
            if ($this->sectionEnabled($option)) {
                continue;
            }
            foreach (array_keys($rules) as $key) {
                foreach ($prefixes as $prefix) {
                    if ($key === $prefix || str_starts_with($key, $prefix.'.')) {
                        $rules[$key] = ['exclude'];
                    }
                }
            }
        }

        return $rules;
    }

    /**
     * Checks that need several fields: document format, primary doctors of the right specialty,
     * a phone for each guardian and the detail of "Otros".
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $type = $this->filled('document_type_id') ? DocumentType::query()->find($this->integer('document_type_id')) : null;
            if ($type && $this->filled('document_number') && ! $type->accepts($this->input('document_number'))) {
                $example = $type->format_example ? " Ejemplo: {$type->format_example}" : '';
                $validator->errors()->add('document_number', "El número no tiene el formato de {$type->name}.{$example}");
            }

            if ($this->sectionEnabled('primary_doctors')) {
                $this->validatePrimaryDoctors($validator);
            }

            $phones = $this->sectionEnabled('work_phone') ? self::PHONE_FIELDS : ['home_phone', 'mobile_phone'];
            foreach ($this->input('guardians') ?? [] as $index => $guardian) {
                if (collect($phones)->every(fn ($field) => empty($guardian[$field]))) {
                    $validator->errors()->add("guardians.{$index}.mobile_phone", 'Ingrese al menos un teléfono del responsable.');
                }
            }

            $needsDetail = $this->sectionEnabled('referral_sources') && ReferralSource::query()
                ->whereIn('id', (array) $this->input('referral_source_ids', []))
                ->where('requires_detail', true)
                ->exists();
            if ($needsDetail && ! $this->filled('referral_source_detail')) {
                $validator->errors()->add('referral_source_detail', 'Indique el detalle de "Otros".');
            }
        }];
    }

    private function validatePrimaryDoctors(Validator $validator): void
    {
        $patient = $this->patient();
        $current = $patient?->primaryDoctors()->pluck('doctor_id', 'specialty_id')->all() ?? [];

        foreach ($this->input('primary_doctors', []) as $index => $item) {
            $doctor = Doctor::query()->find($item['doctor_id']);
            $isCurrent = ($current[$item['specialty_id']] ?? null) === $doctor?->id;

            $valid = $doctor
                && $doctor->type === DoctorType::Internal
                && $doctor->specialty_id === (int) $item['specialty_id']
                && ($doctor->is_active || $isCurrent);

            if (! $valid) {
                $validator->errors()->add("primary_doctors.{$index}.doctor_id", 'El médico de cabecera debe ser un médico activo de esa especialidad.');
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'document_type_id.required' => 'Elija el tipo de documento (obligatorio para mayores de 18 años).',
            'document_number.required' => 'Ingrese el número de documento (obligatorio para mayores de 18 años).',
            'document_number.regex' => 'El documento solo puede tener letras, números y guiones.',
            'document_type_id.exists' => 'El tipo de documento no existe o está inactivo.',
            'referred_by_doctor_id.exists' => 'El médico que refiere no existe o está inactivo.',
            'registered_branch_id.in' => 'No puede registrar pacientes en esa sucursal.',
            'registered_branch_id.prohibited' => 'La sucursal de registro no se puede cambiar.',
            'birth_date.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'guardians.required' => 'Para un menor de edad ingrese al menos un responsable (madre, padre o tutor).',
            'guardians.prohibited' => 'Los datos de madre, padre o responsable solo se registran para menores de 18 años.',
            'guardians.*.relationship.distinct' => 'No repita el parentesco.',
            'guardians.*.document_number.regex' => 'El documento solo puede tener letras, números y guiones.',
            'primary_doctors.*.specialty_id.distinct' => 'Solo puede haber un médico de cabecera por especialidad.',
            'primary_doctors.*.specialty_id.exists' => 'La especialidad no es de médico de cabecera.',
            'insurance.insurer_id.required_with' => 'Elija la aseguradora.',
            'insurance.insurer_id.exists' => 'La aseguradora no existe o está inactiva.',
            'billing.nit.regex' => 'El NIT debe tener 14 dígitos (0614-010190-101-1) o ser un DUI (01234567-8).',
            'billing.nrc.regex' => 'El NRC solo lleva dígitos y un guion antes del último (ej. 123456-7).',
            'referral_source_ids.*.exists' => 'El medio de contacto no existe o está inactivo.',
            'home_phone.regex' => self::PHONE_MESSAGE,
            'mobile_phone.regex' => self::PHONE_MESSAGE,
            'work_phone.regex' => self::PHONE_MESSAGE,
            'guardians.*.home_phone.regex' => self::PHONE_MESSAGE,
            'guardians.*.mobile_phone.regex' => self::PHONE_MESSAGE,
            'guardians.*.work_phone.regex' => self::PHONE_MESSAGE,
        ];
    }

    // ---- Data for the controller --------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function patientData(): array
    {
        $data = collect($this->validated())->only([
            'first_name', 'last_name', 'birth_date', 'sex', 'referred_by_doctor_id', 'district_id', 'address',
            'document_type_id', 'document_number', 'email', 'home_phone', 'mobile_phone', 'work_phone',
            'registered_branch_id',
        ])->all();

        // A type without number (or the reverse) is not stored.
        if (empty($data['document_number'])) {
            $data['document_type_id'] = null;
            $data['document_number'] = null;
        }

        if ($this->sectionEnabled('referral_sources')) {
            $data['referral_source_detail'] = $this->needsReferralDetail() ? $this->validated('referral_source_detail') : null;
        }

        return $data;
    }

    private function needsReferralDetail(): bool
    {
        return ReferralSource::query()->whereIn('id', $this->referralSourceIds())->where('requires_detail', true)->exists();
    }

    /**
     * @return array<int, int> specialty_id => doctor_id
     */
    public function primaryDoctors(): array
    {
        return collect($this->validated('primary_doctors') ?? [])
            ->mapWithKeys(fn ($item) => [(int) $item['specialty_id'] => (int) $item['doctor_id']])
            ->all();
    }

    /**
     * Guardians to store, or null to keep the stored ones untouched (an adult whose minor-age
     * guardians stay as history).
     *
     * @return list<array<string, mixed>>|null
     */
    public function guardians(): ?array
    {
        if (! Patient::isMinorBirthDate(Carbon::parse($this->validated('birth_date')))) {
            return null;
        }

        return array_values($this->validated('guardians', []));
    }

    /**
     * Billing data, or null when every field is empty.
     *
     * @return array<string, mixed>|null
     */
    public function billing(): ?array
    {
        $billing = array_filter($this->validated('billing') ?? [], fn ($value) => $value !== null && $value !== '');

        return $billing === [] ? null : $billing;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function insurance(): ?array
    {
        return $this->validated('insurance') ?: null;
    }

    /**
     * @return list<int>
     */
    public function referralSourceIds(): array
    {
        return array_map('intval', $this->validated('referral_source_ids') ?? []);
    }
}
