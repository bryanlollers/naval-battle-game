<?php

namespace App\Enums;

enum MissionType: string
{
    case Salvage = 'salvage';
    case Battle = 'battle';
    case Boss = 'boss';
}
