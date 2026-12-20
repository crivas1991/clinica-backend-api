<?php

namespace App\Enums;

/** Responsible adult of a minor patient. */
enum GuardianRelationship: string
{
    case Mother = 'mother';
    case Father = 'father';
    case Guardian = 'guardian';

    public function label(): string
    {
        return match ($this) {
            self::Mother => 'Madre',
            self::Father => 'Padre',
            self::Guardian => 'Responsable / tutor',
        };
    }
}
