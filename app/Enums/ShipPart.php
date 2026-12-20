<?php

namespace App\Enums;

enum ShipPart: string
{
    case Hull = 'hull';
    case ArmorPlating = 'armor-plating';
    case Rudder = 'rudder';
    case Sails = 'sails';
    case Bulkheads = 'bulkheads';

    public function label(): string
    {
        return match ($this) {
            self::Hull => 'Hull',
            self::ArmorPlating => 'Armor Plating',
            self::Rudder => 'Rudder',
            self::Sails => 'Sails',
            self::Bulkheads => 'Bulkheads',
        };
    }

    /** The ShipStats property this part improves. */
    public function stat(): string
    {
        return match ($this) {
            self::Hull => 'hullPoints',
            self::ArmorPlating => 'defense',
            self::Rudder => 'evasion',
            self::Sails => 'speed',
            self::Bulkheads => 'criticalResistance',
        };
    }

    /** The owned_ships column that stores this part's upgrade level. */
    public function column(): string
    {
        return str_replace('-', '_', $this->value);
    }

    public function gainPerLevel(ShipType $type): int
    {
        return match ($this) {
            self::Hull => match ($type) {
                ShipType::Sloop => 3,
                ShipType::Brig => 5,
                ShipType::Frigate => 8,
                ShipType::Galleon => 11,
            },
            self::ArmorPlating => match ($type) {
                ShipType::Sloop, ShipType::Brig => 1,
                ShipType::Frigate => 2,
                ShipType::Galleon => 4,
            },
            self::Sails => match ($type) {
                ShipType::Sloop => 6,
                ShipType::Brig => 5,
                ShipType::Frigate => 4,
                ShipType::Galleon => 3,
            },
            self::Rudder, self::Bulkheads => 1,
        };
    }
}
