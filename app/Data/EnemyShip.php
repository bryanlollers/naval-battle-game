<?php

namespace App\Data;

use InvalidArgumentException;

/** One rolled enemy ship for a battle mission. */
final readonly class EnemyShip
{
    public function __construct(
        public string $designId,
        public int $level,
        public ShipUpgrades $upgrades,
        /** A WeaponCatalog design id; the design fixes the weapon's rarity. */
        public string $weaponDesignId,
        public int $weaponEnhancement,
    ) {
        if ($weaponEnhancement < 0 || $weaponEnhancement > WeaponDesign::MAX_ENHANCEMENT) {
            throw new InvalidArgumentException('Weapon enhancement level must be between 0 and '.WeaponDesign::MAX_ENHANCEMENT.'.');
        }
    }
}
