<?php

namespace App\Catalogs;

use App\Data\WeaponDesign;
use App\Data\WeaponType;
use App\Enums\WeaponRarity;
use App\Enums\WeaponTargeting;
use LogicException;

/** The ten weapon types and the fifty named designs built on them: one design per type and rarity. */
final readonly class WeaponCatalog
{
    /** @var array<string, WeaponType> */
    private array $types;

    /** @var array<string, WeaponDesign> */
    private array $designs;

    public function __construct()
    {
        // Provisional per-hit damage, accuracy and common-rarity gold price.
        $types = [
            new WeaponType('standard-cannon', 'Standard Cannon', 100, 90, WeaponTargeting::SingleTarget, 1, 10_000),
            new WeaponType('long-gun', 'Long Gun', 90, 120, WeaponTargeting::SingleTarget, 1, 12_000),
            new WeaponType('heavy-cannon', 'Heavy Cannon', 275, 75, WeaponTargeting::SingleTarget, 1, 16_000),
            new WeaponType('twin-cannon', 'Twin Cannon', 65, 85, WeaponTargeting::SingleTarget, 2, 15_000),
            new WeaponType('carronade', 'Carronade', 130, 80, WeaponTargeting::DistinctTargets, 2, 18_000),
            new WeaponType('swivel-gun', 'Swivel Gun', 55, 100, WeaponTargeting::DistinctTargets, 2, 14_000),
            new WeaponType('mortar', 'Mortar', 375, 70, WeaponTargeting::RandomTargets, 1, 20_000),
            new WeaponType('bombard', 'Bombard', 65, 80, WeaponTargeting::AllEnemies, null, 25_000),
            new WeaponType('scatter-cannon', 'Scatter Cannon', 25, 70, WeaponTargeting::RandomTargets, 3, 22_000),
            new WeaponType('volley-cannon', 'Volley Cannon', 110, 70, WeaponTargeting::AllEnemies, null, 30_000),
        ];

        // Per type, its designs from common to legendary as [id, name]. Ids are permanent; names may be revised.
        $families = [
            'standard-cannon' => [
                ['standard-cannon', 'Standard Cannon'], ['reinforced-cannon', 'Reinforced Cannon'], ['ironfang', 'Ironfang'],
                ['dreadfire', 'Dreadfire'], ['sovereigns-wrath', "Sovereign's Wrath"],
            ],
            'long-gun' => [
                ['long-gun', 'Long Gun'], ['precision-long-gun', 'Precision Long Gun'], ['farshot', 'Farshot'],
                ['horizon-piercer', 'Horizon Piercer'], ['heavens-reach', "Heaven's Reach"],
            ],
            'heavy-cannon' => [
                ['heavy-cannon', 'Heavy Cannon'], ['forged-heavy-cannon', 'Forged Heavy Cannon'], ['hullbreaker', 'Hullbreaker'],
                ['leviathans-fist', "Leviathan's Fist"], ['worldbreaker', 'Worldbreaker'],
            ],
            'twin-cannon' => [
                ['twin-cannon', 'Twin Cannon'], ['reinforced-twin-cannon', 'Reinforced Twin Cannon'], ['double-fang', 'Double Fang'],
                ['twin-fury', 'Twin Fury'], ['twin-calamity', 'Twin Calamity'],
            ],
            'carronade' => [
                ['carronade', 'Carronade'], ['tempered-carronade', 'Tempered Carronade'], ['broadside-reaper', 'Broadside Reaper'],
                ['deck-ravager', 'Deck Ravager'], ['admirals-bane', "Admiral's Bane"],
            ],
            'swivel-gun' => [
                ['swivel-gun', 'Swivel Gun'], ['precision-swivel-gun', 'Precision Swivel Gun'], ['quickfang', 'Quickfang'],
                ['storm-needle', 'Storm Needle'], ['serpents-bite', "Serpent's Bite"],
            ],
            'mortar' => [
                ['mortar', 'Mortar'], ['reinforced-mortar', 'Reinforced Mortar'], ['skybreaker', 'Skybreaker'],
                ['thunderfall', 'Thunderfall'], ['heavens-ruin', "Heaven's Ruin"],
            ],
            'bombard' => [
                ['bombard', 'Bombard'], ['forged-bombard', 'Forged Bombard'], ['ironstorm', 'Ironstorm'],
                ['siegebringer', 'Siegebringer'], ['oceans-wrath', "Ocean's Wrath"],
            ],
            'scatter-cannon' => [
                ['scatter-cannon', 'Scatter Cannon'], ['tempered-scatter-cannon', 'Tempered Scatter Cannon'], ['shrapnel-fang', 'Shrapnel Fang'],
                ['raging-tempest', 'Raging Tempest'], ['maelstrom', 'Maelstrom'],
            ],
            'volley-cannon' => [
                ['volley-cannon', 'Volley Cannon'], ['reinforced-volley-cannon', 'Reinforced Volley Cannon'], ['iron-barrage', 'Iron Barrage'],
                ['crimson-salvo', 'Crimson Salvo'], ['final-judgment', 'Final Judgment'],
            ],
        ];

        $typesById = [];
        $designs = [];

        foreach ($types as $type) {
            $typesById[$type->id] = $type;
            $family = $families[$type->id] ?? throw new LogicException("Weapon type {$type->id} has no designs.");

            foreach (WeaponRarity::cases() as $index => $rarity) {
                [$id, $name] = $family[$index];

                if (isset($designs[$id])) {
                    throw new LogicException("Duplicate weapon design id {$id}.");
                }

                $designs[$id] = new WeaponDesign($id, $name, $type, $rarity);
            }
        }

        $this->types = $typesById;
        $this->designs = $designs;
    }

    /** @return list<WeaponType> */
    public function types(): array
    {
        return array_values($this->types);
    }

    /** @return list<WeaponDesign> Every design, grouped by type and ordered common to legendary. */
    public function all(): array
    {
        return array_values($this->designs);
    }

    public function find(string $id): ?WeaponDesign
    {
        return $this->designs[$id] ?? null;
    }

    /** The design of the given type at the given rarity. Every type has one design per rarity. */
    public function design(WeaponType $type, WeaponRarity $rarity): WeaponDesign
    {
        foreach ($this->designs as $design) {
            if ($design->type === $type && $design->rarity === $rarity) {
                return $design;
            }
        }

        throw new LogicException("No {$rarity->value} design for weapon type {$type->id}.");
    }
}
