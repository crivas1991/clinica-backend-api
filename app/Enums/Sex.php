<?php

namespace App\Enums;

/** Sex recorded in the patient record (same options as the current system). */
enum Sex: string
{
    case Female = 'F';
    case Male = 'M';
}
