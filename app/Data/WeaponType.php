<?php

namespace App\Data;

use App\Enums\WeaponTargeting;
use InvalidArgumentException;

/** The combat mechanics shared by every weapon design of one family: damage, accuracy, targeting and common price. */
final readonly class WeaponType
{
    /**
     * @param  ?int  $count  Hits for single or random targeting, maximum targets for distinct selection, or null for one hit per enemy.
     * @param  int  $basePrice  Gold price of the common design; rarer designs multiply it.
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

    /** The type's default icon, served from public/assets/weapons/<icon>.webp. */
    public function icon(): string
    {
        return $this->id;
    }
}
