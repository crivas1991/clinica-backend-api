<?php

namespace App\Enums;

/** Application roles (spatie/laravel-permission). Values match the `roles.name` column. */
enum RoleName: string
{
    case Admin = 'admin';
    case Recepcion = 'recepcion';
    case Medico = 'medico';

    /** Roles that work in specific branches and therefore need at least one assigned. */
    public function requiresBranches(): bool
    {
        return $this !== self::Admin;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
