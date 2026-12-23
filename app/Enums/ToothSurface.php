<?php

namespace App\Enums;

/** The five surfaces of a tooth. Occlusal is "incisal" on front teeth. */
enum ToothSurface: string
{
    case Occlusal = 'occlusal';
    case Mesial = 'mesial';
    case Distal = 'distal';
    case Vestibular = 'vestibular';
    case Lingual = 'lingual'; // palatal on upper teeth
}
