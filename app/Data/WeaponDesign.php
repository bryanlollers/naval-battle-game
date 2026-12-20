<?php

namespace App\Data;

use App\Enums\WeaponRarity;
use InvalidArgumentException;

/** One named weapon sold in the Foundry: a weapon type at a fixed rarity. */
final readonly class WeaponDesign
{
    public const MAX_ENHANCEMENT = 10;

    /** Base damage of a weapon at 100% damage, common rarity and +0. Provisional balancing value. */
    public const REFERENCE_DAMAGE = 20;

    /** Damage bonus per enhancement level, in percent. */
    public const ENHANCEMENT_DAMAGE_PERCENT_PER_LEVEL = 5;

    /** Each enhancement level costs this percent of the purchase price, times the level being reached. */
    public const ENHANCEMENT_COST_PERCENT_PER_LEVEL = 20;

    public const SELL_PERCENT = 30;

    /**
     * @param  ?string  $iconOverride  An icon of the design's own; null uses its type's icon.
     */
    public function __construct(
        public string $id,
        public string $name,
        public WeaponType $type,
        public WeaponRarity $rarity,
        public ?string $iconOverride = null,
    ) {}

    public function icon(): string
    {
        return $this->iconOverride ?? $this->type->icon();
    }

    /** Gold price to buy this weapon in the Foundry. */
    public function purchasePrice(): int
    {
        return $this->type->basePrice * $this->rarity->priceMultiplier();
    }

    public function sellPrice(int $enhancementLevel): int
    {
        self::assertEnhancement($enhancementLevel);
        $invested = $this->purchasePrice();

        for ($level = 0; $level < $enhancementLevel; $level++) {
            $invested += $this->enhancementCost($level);
        }

        return intdiv($invested * self::SELL_PERCENT, 100);
    }

    /** Gold cost to raise a weapon of this design from $currentLevel to the next enhancement level, or null at the maximum. */
    public function enhancementCost(int $currentLevel): ?int
    {
        self::assertEnhancement($currentLevel);

        if ($currentLevel === self::MAX_ENHANCEMENT) {
            return null;
        }

        return intdiv($this->purchasePrice() * self::ENHANCEMENT_COST_PERCENT_PER_LEVEL * ($currentLevel + 1), 100);
    }

    /** Damage percent per hit after the design's rarity multiplier and the enhancement bonus. */
    public function scaledDamagePercent(int $enhancementLevel): float
    {
        self::assertEnhancement($enhancementLevel);

        return $this->type->damagePercentPerHit
            * $this->rarity->damageMultiplier()
            * (1 + $enhancementLevel * self::ENHANCEMENT_DAMAGE_PERCENT_PER_LEVEL / 100);
    }

    /** Base damage per hit: the reference damage scaled by the weapon's damage percentage, rarity and enhancement. */
    public function baseDamage(int $enhancementLevel): int
    {
        $damage = self::REFERENCE_DAMAGE * $this->scaledDamagePercent($enhancementLevel) / 100;

        return (int) ceil(round($damage, 8));
    }

    private static function assertEnhancement(int $level): void
    {
        if ($level < 0 || $level > self::MAX_ENHANCEMENT) {
            throw new InvalidArgumentException('Weapon enhancement level must be between 0 and '.self::MAX_ENHANCEMENT.'.');
        }
    }
}
