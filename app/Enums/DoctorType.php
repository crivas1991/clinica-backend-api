<?php

namespace App\Enums;

enum DoctorType: string
{
    /** Works at the clinic: has a specialty and at least one branch. */
    case Internal = 'internal';

    /** Only refers patients to the clinic ("Referido por"). */
    case External = 'external';
}
