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
}
