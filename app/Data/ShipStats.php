<?php

namespace App\Data;

/**
 * Percentage stats use whole percentage points. A critical damage value of 150 means a 1.5× multiplier.
 */
final readonly class ShipStats
{
    public function __construct(
        public int $hullPoints,
        public int $attack,
        public int $defense,
        public int $accuracy,
        public int $evasion,
        public int $speed,
        public int $criticalChance,
        public int $criticalDamage,
        public int $criticalResistance,
    ) {}

    /** A flagship's bonus: hull, attack and defense raised to the given percent of their value, rounded half up. */
    public function withFlagshipBonus(int $hullPercent, int $attackPercent, int $defensePercent): self
    {
        return new self(...[
            ...get_object_vars($this),
            'hullPoints' => self::scale($this->hullPoints, $hullPercent),
            'attack' => self::scale($this->attack, $attackPercent),
            'defense' => self::scale($this->defense, $defensePercent),
        ]);
    }

    private static function scale(int $value, int $percent): int
    {
        return (int) round($value * $percent / 100, 0, PHP_ROUND_HALF_UP);
    }
}
