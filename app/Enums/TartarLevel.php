<?php

namespace App\Enums;

/** "Presencia de sarro" of the oral assessment. Not set = "Sin evaluar". */
enum TartarLevel: string
{
    case Mild = 'mild';         // Leve
    case Moderate = 'moderate'; // Moderado
    case Severe = 'severe';     // Severo
}
