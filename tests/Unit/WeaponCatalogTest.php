<?php

namespace Tests\Unit;

use App\Catalogs\WeaponCatalog;
use App\Data\WeaponDesign;
use App\Enums\WeaponRarity;
use App\Enums\WeaponTargeting;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WeaponCatalogTest extends TestCase
{
    public function test_it_lists_the_ten_weapon_designs_in_catalog_order_and_supports_lookup(): void
    {
        $catalog = new WeaponCatalog;
        $expected = [
            ['standard-cannon', 'Standard Cannon', 100, 90, WeaponTargeting::SingleTarget, 1],
            ['long-gun', 'Long Gun', 90, 100, WeaponTargeting::SingleTarget, 1],
            ['heavy-cannon', 'Heavy Cannon', 180, 65, WeaponTargeting::SingleTarget, 1],
            ['twin-cannon', 'Twin Cannon', 65, 85, WeaponTargeting::SingleTarget, 2],
            ['carronade', 'Carronade', 85, 80, WeaponTargeting::DistinctTargets, 2],
            ['swivel-gun', 'Swivel Gun', 55, 100, WeaponTargeting::DistinctTargets, 2],
            ['mortar', 'Mortar', 200, 55, WeaponTargeting::RandomTargets, 1],
            ['bombard', 'Bombard', 65, 80, WeaponTargeting::AllEnemies, null],
            ['scatter-cannon', 'Scatter Cannon', 50, 80, WeaponTargeting::RandomTargets, 3],
            ['volley-cannon', 'Volley Cannon', 90, 60, WeaponTargeting::AllEnemies, null],
        ];

        $actual = [];

        foreach ($catalog->all() as $weapon) {
            $actual[] = [
                $weapon->id,
                $weapon->name,
                $weapon->damagePercentPerHit,
                $weapon->baseAccuracy,
                $weapon->targeting,
                $weapon->count,
            ];

            $this->assertSame($weapon, $catalog->find($weapon->id));
        }

        $this->assertSame($expected, $actual);
        $this->assertNull($catalog->find('unknown-weapon'));
    }

    #[DataProvider('damageCases')]
    public function test_it_scales_relative_damage_per_hit(WeaponRarity $rarity, int $level, float $expected): void
    {
        $weapon = (new WeaponCatalog)->find('long-gun');
        $this->assertInstanceOf(WeaponDesign::class, $weapon);
        $this->assertEqualsWithDelta($expected, $weapon->scaledDamagePercent($rarity, $level), 0.000001);
    }

    public function test_base_damage_scales_the_reference_damage(): void
    {
        $catalog = new WeaponCatalog;
        $this->assertEqualsWithDelta(20.0, $catalog->find('standard-cannon')->baseDamage(WeaponRarity::Common, 0), 0.000001);
        $this->assertEqualsWithDelta(36.0, $catalog->find('heavy-cannon')->baseDamage(WeaponRarity::Common, 0), 0.000001);
        // 90% × 1.30 (rare) × 1.5 (+10) × 20
        $this->assertEqualsWithDelta(35.1, $catalog->find('long-gun')->baseDamage(WeaponRarity::Rare, 10), 0.000001);
    }

    public static function damageCases(): array
    {
        return [
            'common +0' => [WeaponRarity::Common, 0, 90.0],
            'uncommon +0' => [WeaponRarity::Uncommon, 0, 103.5],
            'rare +0' => [WeaponRarity::Rare, 0, 117.0],
            'epic +0' => [WeaponRarity::Epic, 0, 135.0],
            'legendary +0' => [WeaponRarity::Legendary, 0, 157.5],
            'uncommon +1' => [WeaponRarity::Uncommon, 1, 108.675],
            'legendary +10' => [WeaponRarity::Legendary, 10, 236.25],
        ];
    }

    #[DataProvider('invalidEnhancementLevels')]
    public function test_it_rejects_out_of_range_enhancement_levels(int $level): void
    {
        $weapon = (new WeaponCatalog)->find('standard-cannon');
        $this->assertInstanceOf(WeaponDesign::class, $weapon);

        $this->expectException(InvalidArgumentException::class);

        $weapon->scaledDamagePercent(WeaponRarity::Common, $level);
    }

    public static function invalidEnhancementLevels(): array
    {
        return [
            'below minimum' => [-1],
            'above maximum' => [11],
        ];
    }

    public function test_prices_scale_with_rarity_and_enhancement_level(): void
    {
        $cannon = (new WeaponCatalog)->find('standard-cannon');

        $this->assertSame(10_000, $cannon->purchasePrice(WeaponRarity::Common));
        $this->assertSame(80_000, $cannon->purchasePrice(WeaponRarity::Rare));
        $this->assertSame(2_000, $cannon->enhancementCost(WeaponRarity::Common, 0));
        $this->assertSame(20_000, $cannon->enhancementCost(WeaponRarity::Common, 9));
        $this->assertSame(16_000, $cannon->enhancementCost(WeaponRarity::Rare, 0));
        $this->assertNull($cannon->enhancementCost(WeaponRarity::Common, WeaponDesign::MAX_ENHANCEMENT));
    }
}
