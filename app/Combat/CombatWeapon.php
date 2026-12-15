<?php

namespace App\Combat;

use App\Data\WeaponDesign;
use App\Enums\WeaponRarity;
use App\Enums\WeaponTargeting;

/** The snapshotted weapon of a combatant: identity plus the effective values combat needs. */
final readonly class CombatWeapon
{
    /**
     * @param  float  $damage  Base damage per hit after rarity and enhancement.
     * @param  ?int  $count  Hits for single or random targeting, maximum targets for distinct selection, or null for one hit per enemy.
     */
    public function __construct(
        public string $designId,
        public string $name,
        public WeaponRarity $rarity,
        public int $enhancement,
        public float $damage,
        public int $accuracy,
        public WeaponTargeting $targeting,
        public ?int $count,
    ) {}

    public static function fromDesign(WeaponDesign $design, int $enhancement): self
    {
        return new self(
            designId: $design->id,
            name: $design->name,
            rarity: $design->rarity,
            enhancement: $enhancement,
            damage: $design->baseDamage($enhancement),
            accuracy: $design->type->baseAccuracy,
            targeting: $design->type->targeting,
            count: $design->type->count,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'designId' => $this->designId,
            'name' => $this->name,
            'rarity' => $this->rarity->value,
            'enhancement' => $this->enhancement,
            'damage' => $this->damage,
            'accuracy' => $this->accuracy,
            'targeting' => $this->targeting->value,
            'count' => $this->count,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            designId: $data['designId'],
            name: $data['name'],
            rarity: WeaponRarity::from($data['rarity']),
            enhancement: $data['enhancement'],
            damage: (float) $data['damage'],
            accuracy: $data['accuracy'],
            targeting: WeaponTargeting::from($data['targeting']),
            count: $data['count'],
        );
    }
}
