<?php

namespace App\Actions;

use App\Catalogs\WeaponCatalog;
use App\Data\EnemyShip;
use App\Data\MissionDefinition;
use App\Data\ShipUpgrades;
use App\Enums\ShipFaction;
use App\Enums\WeaponRarity;
use InvalidArgumentException;
use Random\Randomizer;

/**
 * Rolls one enemy ship for a battle mission: a ship of the player's opposing faction, with a type drawn from the
 * subarea's weights and a level within its range. The weapon type is random; the level decides the ship's part upgrades,
 * the weapon's rarity (and so its design within the type) and its enhancement.
 */
final readonly class RollEnemyShip
{
    /** Enemy levels per part upgrade level: every part gains +1 each 5 levels, reaching +10 at level 50. */
    public const LEVELS_PER_UPGRADE = 5;

    /** Enemy levels per weapon rarity step: one rarity per sea. */
    public const LEVELS_PER_RARITY = 10;

    public function __construct(
        private WeaponCatalog $weapons = new WeaponCatalog,
        private Randomizer $randomizer = new Randomizer,
    ) {}

    public function execute(MissionDefinition $mission, ShipFaction $playerFaction): EnemyShip
    {
        $designId = $mission->rollEnemyShipDesignId($playerFaction, $this->randomizer);
        $level = $mission->rollEnemyLevel($this->randomizer);
        $types = $this->weapons->types();
        $type = $types[$this->randomizer->getInt(0, count($types) - 1)];

        return new EnemyShip(
            designId: $designId,
            level: $level,
            upgrades: self::upgradesFor($level),
            weaponDesignId: $this->weapons->design($type, self::rarityFor($level))->id,
            weaponEnhancement: self::enhancementFor($level),
        );
    }

    /** Every part at floor(level ÷ 5), capped at the maximum upgrade level. */
    public static function upgradesFor(int $level): ShipUpgrades
    {
        self::assertLevel($level);
        $partLevel = min(ShipUpgrades::MAX_LEVEL, intdiv($level, self::LEVELS_PER_UPGRADE));

        return new ShipUpgrades($partLevel, $partLevel, $partLevel, $partLevel, $partLevel);
    }

    /** Common at 1–10, uncommon at 11–20, rare at 21–30, epic at 31–40, legendary at 41–50. */
    public static function rarityFor(int $level): WeaponRarity
    {
        self::assertLevel($level);
        $rarities = WeaponRarity::cases();

        return $rarities[min(count($rarities) - 1, intdiv($level - 1, self::LEVELS_PER_RARITY))];
    }

    /** +0 at the first level of each rarity band, rising to +9 at its last. */
    public static function enhancementFor(int $level): int
    {
        self::assertLevel($level);

        return ($level - 1) % self::LEVELS_PER_RARITY;
    }

    private static function assertLevel(int $level): void
    {
        if ($level < 1) {
            throw new InvalidArgumentException('Enemy level must be at least 1.');
        }
    }
}
