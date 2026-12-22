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
        'admin' => ['users.manage', 'catalogs.manage', 'doctors.refer', 'patients.manage', 'settings.manage'],
        // doctors.refer: quick creation of a referring doctor while registering a patient.
        // patients.manage: register and edit patient records (doctors only read them).
        // settings.manage: Configuración module (admin).
        'recepcion' => ['doctors.refer', 'patients.manage'],
        'medico' => ['doctors.refer'],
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
