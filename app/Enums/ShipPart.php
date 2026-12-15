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

    public function bonusPercentPerLevel(): int
    {
        // Provisional rates. Balance each part independently.
        return match ($this) {
            self::Hull => 5,
            self::ArmorPlating => 5,
            self::Rudder => 5,
            self::Sails => 5,
            self::Bulkheads => 5,
        };
    }
}
