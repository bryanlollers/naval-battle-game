<?php

namespace App\Enums;

enum ExpeditionStatus: string
{
    case Active = 'active';
    case Lost = 'lost';
    case Abandoned = 'abandoned';
}
