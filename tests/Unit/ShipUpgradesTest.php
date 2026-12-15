<?php

namespace Tests\Unit;

use App\Data\ShipUpgrades;
use App\Enums\ShipType;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShipUpgradesTest extends TestCase
{
    public function test_default_upgrades_preserve_base_stats(): void
    {
        foreach (ShipType::cases() as $type) {
            $baseStats = $type->baseStats();

            $this->assertEquals($baseStats, (new ShipUpgrades)->applyTo($baseStats));
        }
    }

    public function test_each_part_scales_only_its_own_stat_from_the_original_base(): void
    {
        $baseStats = ShipType::Sloop->baseStats();
        $upgrades = new ShipUpgrades(hull: 2, armorPlating: 3, rudder: 10, sails: 4, bulkheads: 6);
        $stats = $upgrades->applyTo($baseStats);

        $this->assertSame([
            'hullPoints' => 94,
            'attack' => 25,
            'defense' => 12,
            'accuracy' => 90,
            'evasion' => 60,
            'speed' => 144,
            'criticalChance' => 15,
            'criticalDamage' => 150,
            'criticalResistance' => 7,
        ], get_object_vars($stats));
        $this->assertSame(85, $baseStats->hullPoints);
        $this->assertSame(40, $baseStats->evasion);
        $this->assertEquals($stats, $upgrades->applyTo($baseStats));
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
