<?php

namespace App\Enums;

enum ExpeditionNodeType: string
{
    case Battle = 'battle';
    case Elite = 'elite';
    case Repair = 'repair';
    case Boss = 'boss';
    case Treasure = 'treasure';
    case Event = 'event';
    case Shop = 'shop';

    public function isBattle(): bool
    {
        return in_array($this, [self::Battle, self::Elite, self::Boss], true);
    }
}
