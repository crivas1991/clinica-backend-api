<?php

namespace App\Support;

use App\Enums\DoctorType;
use App\Models\Doctor;
use App\Models\User;

/**
 * Who may change the clinical data kept per doctor (odontogram, oral assessment, cuadro clínico):
 * the doctor their own (odontogram.manage, linked to an internal doctor record) and the admin any
 * (odontogram.manage_any). Reading is clinical.view (doctors and admin; never reception).
 */
final class ClinicalAccess
{
    public static function canEdit(User $user, Doctor $doctor): bool
    {
        return $user->can('odontogram.manage_any')
            || ($user->can('odontogram.manage') && $user->doctor?->id === $doctor->id);
    }

    /** Only the doctor themself (e.g. registering abonos, decision 22-12-2026). */
    public static function isOwner(User $user, Doctor $doctor): bool
    {
        return $user->can('odontogram.manage') && $user->doctor?->id === $doctor->id;
    }

    /** The user's own internal doctor record, if any. */
    public static function ownDoctor(User $user): ?Doctor
    {
        return $user->doctor?->type === DoctorType::Internal ? $user->doctor : null;
    }
}
