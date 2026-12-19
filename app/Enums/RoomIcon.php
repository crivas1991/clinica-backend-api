<?php

namespace App\Enums;

/**
 * Icons a room card can show on the assignments board. Closed list: the frontend maps each value
 * to an icon component.
 */
enum RoomIcon: string
{
    case Stethoscope = 'stethoscope';
    case Tooth = 'tooth';
    case Heart = 'heart';
    case Baby = 'baby';
    case Ultrasound = 'ultrasound';
    case Bone = 'bone';
    case Eye = 'eye';
    case Ear = 'ear';
    case Brain = 'brain';
    case Syringe = 'syringe';
    case Bandage = 'bandage';
    case Bed = 'bed';
    case Microscope = 'microscope';
    case Physiotherapy = 'physiotherapy';
}
