<?php

namespace App\Enums;

/** "Enfermedad periodontal" of the oral assessment. Not set = "Sin evaluar". */
enum PeriodontalCondition: string
{
    case Gingivitis = 'gingivitis';
    case Periodontitis = 'periodontitis';
}
