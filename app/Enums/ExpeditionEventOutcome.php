<?php

namespace App\Enums;

enum ExpeditionEventOutcome: string
{
    case Windfall = 'windfall';
    case Storm = 'storm';
    case Salvage = 'salvage';
}
