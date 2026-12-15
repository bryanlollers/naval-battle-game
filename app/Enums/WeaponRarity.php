<?php

namespace App\Enums;

enum WeaponRarity: string
{
    case Common = 'common';
    case Uncommon = 'uncommon';
    case Rare = 'rare';
    case Epic = 'epic';
    case Legendary = 'legendary';

    public function damageMultiplier(): float
    {
        return match ($this) {
            self::Common => 1.00,
            self::Uncommon => 1.15,
            self::Rare => 1.30,
            self::Epic => 1.50,
            self::Legendary => 1.75,
        };
    }

    /** Multiplier on a weapon type's base gold price, for purchases and enhancements. */
    public function priceMultiplier(): int
    {
        return match ($this) {
            self::Common => 1,
            self::Uncommon => 3,
            self::Rare => 8,
            self::Epic => 20,
            self::Legendary => 50,
        };
    }

    /** The sea whose opening makes this rarity available in the Foundry. Legendary waits for the final sea. */
    public function unlockSeaId(): string
    {
        return match ($this) {
            self::Common => 'lantern-sea',
            self::Uncommon => 'trade-wind-sea',
            self::Rare => 'ironwater-sea',
            self::Epic => 'stormglass-sea',
            self::Legendary => 'far-horizon-sea',
        };
    }
}
