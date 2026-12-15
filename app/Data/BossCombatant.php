<?php

namespace App\Data;

use App\Catalogs\PlayerProgressionCatalog;
use App\Enums\BossRole;
use App\Enums\ShipType;
use InvalidArgumentException;

/** One fixed ship of a boss fleet. Its design is the player's opposing faction's ship of this type. */
final readonly class BossCombatant
{
    public function __construct(
        public string $name,
        public BossRole $role,
        public ShipType $shipType,
        public int $level,
        /** A WeaponCatalog design id. */
        public string $weaponDesignId,
        public int $weaponEnhancement,
    ) {
        if ($level < PlayerProgressionCatalog::MIN_LEVEL || $level > PlayerProgressionCatalog::MAX_LEVEL) {
            throw new InvalidArgumentException("Boss ship [{$name}] level must be between ".PlayerProgressionCatalog::MIN_LEVEL.' and '.PlayerProgressionCatalog::MAX_LEVEL.'.');
        }

        if ($weaponEnhancement < 0 || $weaponEnhancement > WeaponDesign::MAX_ENHANCEMENT) {
            throw new InvalidArgumentException("Boss ship [{$name}] weapon enhancement must be between 0 and ".WeaponDesign::MAX_ENHANCEMENT.'.');
        }
    }
}
