<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Optional sections and fields of the patient record (Configuración → Pacientes). A disabled
 * option is not shown, is never required and the API leaves its stored data untouched.
 *
 * The primary care specialties are not stored here: they are the `is_primary_care` flag of each
 * specialty.
 */
final class PatientFormSettings
{
    public const KEY = 'patients.form';

    /** Initial values (decision 21-12-2026: dental clinic). */
    public const DEFAULTS = [
        'referred_by' => true,
        'primary_doctors' => true,
        'work_phone' => false,
        'insurance' => false,
        'billing' => true,
        'referral_sources' => false,
    ];

    /**
     * @return array<string, bool>
     */
    public static function all(): array
    {
        $stored = Setting::query()->where('key', self::KEY)->value('value');
        $stored = is_string($stored) ? json_decode($stored, true) : $stored;

        $values = [];
        foreach (self::DEFAULTS as $option => $default) {
            $values[$option] = is_array($stored) && is_bool($stored[$option] ?? null) ? $stored[$option] : $default;
        }

        return $values;
    }

    public static function enabled(string $option): bool
    {
        return self::all()[$option] ?? false;
    }

    /**
     * @param  array<string, bool>  $values
     */
    public static function save(array $values, int $userId): void
    {
        Setting::query()->updateOrCreate(
            ['key' => self::KEY],
            ['value' => array_intersect_key($values, self::DEFAULTS), 'updated_by' => $userId],
        );
    }
}
