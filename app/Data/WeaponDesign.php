<?php

namespace App\Data;

use App\Enums\WeaponRarity;
use App\Enums\WeaponTargeting;
use InvalidArgumentException;

final readonly class WeaponDesign
{
    public const MAX_ENHANCEMENT = 10;

    /** Base damage of a weapon at 100% damage, common rarity and +0. Provisional balancing value. */
    public const REFERENCE_DAMAGE = 20;

    /** Each enhancement level costs this percent of the purchase price, times the level being reached. */
    public const ENHANCEMENT_COST_PERCENT_PER_LEVEL = 20;

    /**
     * @param  ?int  $count  Hits for single or random targeting, maximum targets for distinct selection, or null for one hit per enemy.
     */
    public function __construct(
        public string $id,
        public string $name,
        public int $damagePercentPerHit,
        public int $baseAccuracy,
        public WeaponTargeting $targeting,
        public ?int $count,
        public int $basePrice,
    ) {
        if ($basePrice <= 0) {
            throw new InvalidArgumentException('Weapon base price must be positive.');
        }
    }

    /** Gold price to buy this weapon at the given rarity in the Foundry. */
    public function purchasePrice(WeaponRarity $rarity): int
    {
        return $this->basePrice * $rarity->priceMultiplier();
    }

    /** Gold cost to raise a weapon of this design from $currentLevel to the next enhancement level, or null at the maximum. */
    public function enhancementCost(WeaponRarity $rarity, int $currentLevel): ?int
    {
        if ($currentLevel < 0 || $currentLevel > self::MAX_ENHANCEMENT) {
            throw new InvalidArgumentException('Weapon enhancement level must be between 0 and '.self::MAX_ENHANCEMENT.'.');
        }

        if ($currentLevel === self::MAX_ENHANCEMENT) {
            return null;
        }

        return intdiv($this->purchasePrice($rarity) * self::ENHANCEMENT_COST_PERCENT_PER_LEVEL * ($currentLevel + 1), 100);
    }

    public function scaledDamagePercent(WeaponRarity $rarity, int $enhancementLevel): float
    {
        if ($enhancementLevel < 0 || $enhancementLevel > self::MAX_ENHANCEMENT) {
            throw new InvalidArgumentException('Weapon enhancement level must be between 0 and '.self::MAX_ENHANCEMENT.'.');
        }

        return $this->damagePercentPerHit * $rarity->damageMultiplier() * (1 + $enhancementLevel * 0.05);
    }

    /** Base damage per hit: the reference damage scaled by the weapon's damage percentage, rarity and enhancement. */
    public function baseDamage(WeaponRarity $rarity, int $enhancementLevel): float
    {
        return self::REFERENCE_DAMAGE * $this->scaledDamagePercent($rarity, $enhancementLevel) / 100;
    }
}
