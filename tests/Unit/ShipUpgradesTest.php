<?php

namespace Tests\Unit;

use App\Data\ShipUpgrades;
use App\Enums\ShipType;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShipUpgradesTest extends TestCase
{
    public function test_repair_cost_is_one_percent_of_the_construction_price(): void
    {
        $this->assertSame([500, 1_000, 1_500, 2_000], array_map(fn (ShipType $type) => $type->repairCost(), ShipType::cases()));
        $this->assertSame(50, (new ShipUpgrades(10, 10, 10, 10, 10))->totalLevel());
    }

    public function test_maximum_upgrades_by_ship_type(): void
    {
        $expected = [
            'sloop' => [161, 25, 16, 89, 50, 180, 15, 150, 15],
            'brig' => [189, 35, 34, 97, 30, 150, 25, 175, 20],
            'frigate' => [228, 45, 54, 90, 27, 120, 15, 150, 25],
            'galleon' => [275, 49, 75, 90, 15, 90, 10, 200, 30],
        ];

        foreach (ShipType::cases() as $type) {
            $this->assertSame($expected[$type->value], array_values(get_object_vars(ShipUpgrades::max()->applyTo($type))));
        }
    }

    public function test_default_upgrades_preserve_base_stats(): void
    {
        foreach (ShipType::cases() as $type) {
            $baseStats = $type->baseStats();

            $this->assertEquals($baseStats, (new ShipUpgrades)->applyTo($type));
        }
    }

    public function test_each_part_scales_only_its_own_stat_from_the_original_base(): void
    {
        $type = ShipType::Sloop;
        $baseStats = $type->baseStats();
        $upgrades = new ShipUpgrades(hull: 2, armorPlating: 3, rudder: 10, sails: 4, bulkheads: 6);
        $stats = $upgrades->applyTo($type);

        $this->assertSame([
            'hullPoints' => 137,
            'attack' => 25,
            'defense' => 9,
            'accuracy' => 89,
            'evasion' => 50,
            'speed' => 144,
            'criticalChance' => 15,
            'criticalDamage' => 150,
            'criticalResistance' => 11,
        ], get_object_vars($stats));
        $this->assertSame(131, $baseStats->hullPoints);
        $this->assertSame(40, $baseStats->evasion);
        $this->assertEquals($stats, $upgrades->applyTo($type));
    }

    #[DataProvider('invalidLevels')]
    public function test_it_rejects_part_levels_outside_the_supported_range(array $levels): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ShipUpgrades(...$levels);
    }

    public static function invalidLevels(): array
    {
        return [
            'hull below zero' => [['hull' => -1]],
            'armor above maximum' => [['armorPlating' => 11]],
            'rudder below zero' => [['rudder' => -1]],
            'sails above maximum' => [['sails' => 11]],
            'bulkheads above maximum' => [['bulkheads' => 11]],
        ];
    }

    public function test_upgrade_cost_scales_with_ship_type_and_level(): void
    {
        $this->assertSame(2_500, ShipUpgrades::cost(ShipType::Sloop, 0));
        $this->assertSame(25_000, ShipUpgrades::cost(ShipType::Sloop, 9));
        $this->assertSame(10_000, ShipUpgrades::cost(ShipType::Galleon, 0));
        $this->assertNull(ShipUpgrades::cost(ShipType::Galleon, ShipUpgrades::MAX_LEVEL));
    }
}
