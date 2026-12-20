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
    public function test_it_lists_the_ten_weapon_types_in_catalog_order(): void
    {
        $expected = [
            ['standard-cannon', 'Standard Cannon', 100, 90, WeaponTargeting::SingleTarget, 1, 10_000],
            ['long-gun', 'Long Gun', 90, 120, WeaponTargeting::SingleTarget, 1, 12_000],
            ['heavy-cannon', 'Heavy Cannon', 275, 75, WeaponTargeting::SingleTarget, 1, 16_000],
            ['twin-cannon', 'Twin Cannon', 65, 85, WeaponTargeting::SingleTarget, 2, 15_000],
            ['carronade', 'Carronade', 130, 80, WeaponTargeting::DistinctTargets, 2, 18_000],
            ['swivel-gun', 'Swivel Gun', 55, 100, WeaponTargeting::DistinctTargets, 2, 14_000],
            ['mortar', 'Mortar', 375, 70, WeaponTargeting::RandomTargets, 1, 20_000],
            ['bombard', 'Bombard', 65, 80, WeaponTargeting::AllEnemies, null, 25_000],
            ['scatter-cannon', 'Scatter Cannon', 25, 70, WeaponTargeting::RandomTargets, 3, 22_000],
            ['volley-cannon', 'Volley Cannon', 110, 70, WeaponTargeting::AllEnemies, null, 30_000],
        ];

        $actual = array_map(fn ($type) => [
            $type->id, $type->name, $type->damagePercentPerHit, $type->baseAccuracy, $type->targeting, $type->count, $type->basePrice,
        ], (new WeaponCatalog)->types());

        $this->assertSame($expected, $actual);
    }

    public function test_every_type_has_one_uniquely_named_design_per_rarity(): void
    {
        $catalog = new WeaponCatalog;
        $designs = $catalog->all();

        $this->assertCount(50, $designs);
        $this->assertCount(50, array_unique(array_map(fn (WeaponDesign $design) => $design->id, $designs)));
        $this->assertCount(50, array_unique(array_map(fn (WeaponDesign $design) => $design->name, $designs)));

        foreach ($catalog->types() as $type) {
            foreach (WeaponRarity::cases() as $rarity) {
                $design = $catalog->design($type, $rarity);
                $this->assertSame($type, $design->type);
                $this->assertSame($rarity, $design->rarity);
                $this->assertSame($design, $catalog->find($design->id));
                $this->assertMatchesRegularExpression('/^[a-z]+(-[a-z]+)*$/', $design->id);
            }

            // Common designs keep their type's id and name.
            $common = $catalog->design($type, WeaponRarity::Common);
            $this->assertSame([$type->id, $type->name], [$common->id, $common->name]);
        }

        $this->assertNull($catalog->find('unknown-weapon'));
    }

    public function test_the_standard_cannon_family(): void
    {
        $catalog = new WeaponCatalog;
        $expected = [
            ['standard-cannon', 'Standard Cannon', WeaponRarity::Common, 20.0, 10_000],
            ['reinforced-cannon', 'Reinforced Cannon', WeaponRarity::Uncommon, 23.0, 30_000],
            ['ironfang', 'Ironfang', WeaponRarity::Rare, 26.0, 80_000],
            ['dreadfire', 'Dreadfire', WeaponRarity::Epic, 30.0, 200_000],
            ['sovereigns-wrath', "Sovereign's Wrath", WeaponRarity::Legendary, 35.0, 500_000],
        ];

        foreach ($expected as [$id, $name, $rarity, $damage, $price]) {
            $design = $catalog->find($id);
            $this->assertSame([$name, 'standard-cannon', $rarity, $price], [$design->name, $design->type->id, $design->rarity, $design->purchasePrice()]);
            $this->assertEqualsWithDelta($damage, $design->baseDamage(0), 0.000001);
            $this->assertSame('standard-cannon', $design->icon());
        }
    }

    #[DataProvider('damageCases')]
    public function test_rarity_scales_damage_exactly_once(string $id, int $level, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, (new WeaponCatalog)->find($id)->scaledDamagePercent($level), 0.000001);
    }

    public static function damageCases(): array
    {
        // The long gun family: 90% damage per hit.
        return [
            'common +0' => ['long-gun', 0, 90.0],
            'uncommon +0' => ['precision-long-gun', 0, 103.5],
            'rare +0' => ['farshot', 0, 117.0],
            'epic +0' => ['horizon-piercer', 0, 135.0],
            'legendary +0' => ['heavens-reach', 0, 157.5],
            'uncommon +1' => ['precision-long-gun', 1, 108.675],
            'legendary +10' => ['heavens-reach', 10, 236.25],
        ];
    }

    public function test_base_damage_scales_the_reference_damage(): void
    {
        $catalog = new WeaponCatalog;
        $damage = [
            'scatter-cannon' => [5, 14],
            'heavy-cannon' => [55, 145],
            'mortar' => [75, 197],
            'volley-cannon' => [22, 58],
            'carronade' => [26, 69],
            'long-gun' => [18, 48],
        ];

        foreach ($damage as $id => [$base, $maximum]) {
            $common = $catalog->find($id);
            $legendary = $catalog->design($common->type, WeaponRarity::Legendary);
            $this->assertSame($base, $common->baseDamage(0), $id);
            $this->assertSame($maximum, $legendary->baseDamage(WeaponDesign::MAX_ENHANCEMENT), $id);
        }

        $this->assertSame(36, $catalog->find('farshot')->baseDamage(10));
        $this->assertSame(32, $catalog->find('heavens-reach')->baseDamage(0));
        $this->assertSame(34, $catalog->find('heavens-reach')->baseDamage(1));
        $this->assertSame(28, $catalog->find('standard-cannon')->baseDamage(8));
    }

    #[DataProvider('invalidEnhancementLevels')]
    public function test_it_rejects_out_of_range_enhancement_levels(int $level): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new WeaponCatalog)->find('standard-cannon')->scaledDamagePercent($level);
    }

    public static function invalidEnhancementLevels(): array
    {
        return [
            'below minimum' => [-1],
            'above maximum' => [11],
        ];
    }

    public function test_enhancement_costs_scale_with_the_purchase_price_and_level(): void
    {
        $catalog = new WeaponCatalog;
        $cannon = $catalog->find('standard-cannon');

        $this->assertSame(2_000, $cannon->enhancementCost(0));
        $this->assertSame(20_000, $cannon->enhancementCost(9));
        $this->assertSame(16_000, $catalog->find('ironfang')->enhancementCost(0));
        $this->assertNull($cannon->enhancementCost(WeaponDesign::MAX_ENHANCEMENT));
    }
}
