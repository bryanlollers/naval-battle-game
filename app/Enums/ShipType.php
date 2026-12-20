<?php

namespace App\Enums;

use App\Data\ShipStats;

enum ShipType: string
{
    case Sloop = 'sloop';
    case Brig = 'brig';
    case Frigate = 'frigate';
    case Galleon = 'galleon';

    public const REPAIR_COST_PERCENT = 1;

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function role(): string
    {
        return match ($this) {
            self::Sloop => 'Evasive skirmisher',
            self::Brig => 'Precision attacker',
            self::Frigate => 'Balanced heavy warship',
            self::Galleon => 'Heavy assault ship',
        };
    }

    /** Gold it costs to build a ship of this type. */
    public function buildCost(): int
    {
        return match ($this) {
            self::Sloop => 50_000,
            self::Brig => 100_000,
            self::Frigate => 150_000,
            self::Galleon => 200_000,
        };
    }

    public function repairCost(): int
    {
        return intdiv($this->buildCost() * self::REPAIR_COST_PERCENT, 100);
    }

    /** Days a ship of this type spends under construction. */
    public function buildDays(): int
    {
        return match ($this) {
            self::Sloop => 2,
            self::Brig => 4,
            self::Frigate => 6,
            self::Galleon => 8,
        };
    }

    public function baseStats(): ShipStats
    {
        // Provisional values for ship type identity and future balancing.
        return match ($this) {
            self::Sloop => new ShipStats(
                hullPoints: 131,
                attack: 25,
                defense: 6,
                accuracy: 89,
                evasion: 40,
                speed: 120,
                criticalChance: 15,
                criticalDamage: 150,
                criticalResistance: 5,
            ),
            self::Brig => new ShipStats(
                hullPoints: 139,
                attack: 35,
                defense: 24,
                accuracy: 97,
                evasion: 20,
                speed: 100,
                criticalChance: 25,
                criticalDamage: 175,
                criticalResistance: 10,
            ),
            self::Frigate => new ShipStats(
                hullPoints: 148,
                attack: 45,
                defense: 34,
                accuracy: 90,
                evasion: 17,
                speed: 80,
                criticalChance: 15,
                criticalDamage: 150,
                criticalResistance: 15,
            ),
            self::Galleon => new ShipStats(
                hullPoints: 165,
                attack: 49,
                defense: 35,
                accuracy: 90,
                evasion: 5,
                speed: 60,
                criticalChance: 10,
                criticalDamage: 200,
                criticalResistance: 20,
            ),
        };
    }
}
