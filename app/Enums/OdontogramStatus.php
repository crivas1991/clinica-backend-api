<?php

namespace App\Enums;

/** "Prestación" of an odontogram mark: its color. */
enum OdontogramStatus: string
{
    case Existing = 'existing';   // red
    case Required = 'required';   // blue
    case Performed = 'performed'; // green
    case Other = 'other';         // yellow
}
