<?php

namespace App\Catalogs;

use App\Data\WeaponDesign;
use App\Enums\WeaponTargeting;

final readonly class WeaponCatalog
{
    /** @var array<string, WeaponDesign> */
    private array $designs;

    public function __construct()
    {
        // Provisional per-hit damage, accuracy and common-rarity gold price.
        $weapons = [
            new WeaponDesign(
                id: 'standard-cannon',
                name: 'Standard Cannon',
                damagePercentPerHit: 100,
                baseAccuracy: 90,
                targeting: WeaponTargeting::SingleTarget,
                count: 1,
                basePrice: 10_000,
            ),
            new WeaponDesign(
                id: 'long-gun',
                name: 'Long Gun',
                damagePercentPerHit: 90,
                baseAccuracy: 100,
                targeting: WeaponTargeting::SingleTarget,
                count: 1,
                basePrice: 12_000,
            ),
            new WeaponDesign(
                id: 'heavy-cannon',
                name: 'Heavy Cannon',
                damagePercentPerHit: 180,
                baseAccuracy: 65,
                targeting: WeaponTargeting::SingleTarget,
                count: 1,
                basePrice: 16_000,
            ),
            new WeaponDesign(
                id: 'twin-cannon',
                name: 'Twin Cannon',
                damagePercentPerHit: 65,
                baseAccuracy: 85,
                targeting: WeaponTargeting::SingleTarget,
                count: 2,
                basePrice: 15_000,
            ),
            new WeaponDesign(
                id: 'carronade',
                name: 'Carronade',
                damagePercentPerHit: 85,
                baseAccuracy: 80,
                targeting: WeaponTargeting::DistinctTargets,
                count: 2,
                basePrice: 18_000,
            ),
            new WeaponDesign(
                id: 'swivel-gun',
                name: 'Swivel Gun',
                damagePercentPerHit: 55,
                baseAccuracy: 100,
                targeting: WeaponTargeting::DistinctTargets,
                count: 2,
                basePrice: 14_000,
            ),
            new WeaponDesign(
                id: 'mortar',
                name: 'Mortar',
                damagePercentPerHit: 200,
                baseAccuracy: 55,
                targeting: WeaponTargeting::RandomTargets,
                count: 1,
                basePrice: 20_000,
            ),
            new WeaponDesign(
                id: 'bombard',
                name: 'Bombard',
                damagePercentPerHit: 65,
                baseAccuracy: 80,
                targeting: WeaponTargeting::AllEnemies,
                count: null,
                basePrice: 25_000,
            ),
            new WeaponDesign(
                id: 'scatter-cannon',
                name: 'Scatter Cannon',
                damagePercentPerHit: 50,
                baseAccuracy: 80,
                targeting: WeaponTargeting::RandomTargets,
                count: 3,
                basePrice: 22_000,
            ),
            new WeaponDesign(
                id: 'volley-cannon',
                name: 'Volley Cannon',
                damagePercentPerHit: 90,
                baseAccuracy: 60,
                targeting: WeaponTargeting::AllEnemies,
                count: null,
                basePrice: 30_000,
            ),
        ];

        $designs = [];
        foreach ($weapons as $weapon) {
            $designs[$weapon->id] = $weapon;
        }

        $this->designs = $designs;
    }

    /** @return list<WeaponDesign> */
    public function all(): array
    {
        return array_values($this->designs);
    }

    public function find(string $id): ?WeaponDesign
    {
        return $this->designs[$id] ?? null;
    }
}
