<?php

namespace App\Enums;

enum ExpeditionNodeState: string
{
    case Locked = 'locked';
    case Available = 'available';
    case Active = 'active';
    case Completed = 'completed';
    case Bypassed = 'bypassed';
}
