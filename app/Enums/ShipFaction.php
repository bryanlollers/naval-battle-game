<?php

namespace App\Enums;

enum ShipFaction: string
{
    case Naval = 'naval';
    case Pirate = 'pirate';
    case Ghost = 'ghost';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** The faction a player of this faction fights in missions. Ghosts are reserved for future plans. */
    public function opponent(): self
    {
        return match ($this) {
            self::Naval => self::Pirate,
            self::Pirate => self::Naval,
            self::Ghost => throw new \LogicException('Ghost faction has no mission opponent yet.'),
        };
    }
}
