<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles and permissions. Each module adds its permissions here as it is built.
 * Idempotent.
 */
class RoleSeeder extends Seeder
{
    /**
     * @var array<string, list<string>> role => permissions
     */
    private const ROLES = [
        'admin' => ['users.manage', 'catalogs.manage', 'doctors.refer', 'patients.manage', 'settings.manage', 'clinical.view', 'odontogram.manage_any', 'medical_background.manage', 'budgets.view', 'medications.create'],
        // doctors.refer: quick creation of a referring doctor while registering a patient.
        // patients.manage: register and edit patient records (doctors only read them).
        // settings.manage: Configuración module (admin).
        // clinical.view: see every doctor's odontogram and oral assessment (doctors and admin; not reception).
        // odontogram.manage: edit one's OWN odontogram and oral assessment (doctors, linked to a doctor record).
        // odontogram.manage_any: edit any doctor's (admin); every change goes to the bitácora.
        //   Both also cover the cuadro clínico, kept per doctor like the odontogram.
        // medical_background.manage: edit the patient's antecedentes, shared by every doctor.
        // budgets.view: see the budgets and abonos (every role, reception included). Editing them
        //   follows the cuadro clínico rules; abonos are registered only by the doctor who owns it.
        // medications.create: quick-register a medication from a receta (the admin also corrects
        //   and deactivates them with catalogs.manage). prescriptions.manage: issue recetas (doctors).
        'recepcion' => ['doctors.refer', 'patients.manage', 'budgets.view'],
        'medico' => ['doctors.refer', 'clinical.view', 'odontogram.manage', 'medical_background.manage', 'budgets.view', 'medications.create', 'prescriptions.manage'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ROLES as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName);

            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission);
            }

            $role->syncPermissions($permissions);
        }
    }
}
