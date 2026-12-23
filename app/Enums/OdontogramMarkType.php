<?php

namespace App\Enums;

/**
 * Kind of odontogram mark. "Arreglo" paints one surface of a tooth; the others mark the whole
 * tooth with a symbol.
 */
enum OdontogramMarkType: string
{
    case Filling = 'filling';                          // Arreglo (per surface)
    case Extraction = 'extraction';                    // Extracción / Ausencia ✕
    case FixedProsthesis = 'fixed_prosthesis';         // Prótesis fija □
    case RemovableProsthesis = 'removable_prosthesis'; // Prótesis removible ═
    case Crown = 'crown';                              // Corona ○

    public function isPerSurface(): bool
    {
        return $this === self::Filling;
    }
}
