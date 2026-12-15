<?php

namespace App\Enums;

enum WeaponTargeting: string
{
    case SingleTarget = 'single-target';
    case DistinctTargets = 'distinct-targets';
    case RandomTargets = 'random-targets';
    case AllEnemies = 'all-enemies';
}
