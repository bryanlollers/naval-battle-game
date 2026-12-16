<?php

namespace Tests\Unit;

use App\Actions\RollEnemyShip;
use App\Catalogs\MissionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Enums\ShipFaction;
use App\Enums\WeaponRarity;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class RollEnemyShipTest extends TestCase
{
    /** @return array<string, array{int, int, WeaponRarity, int}> */
    public static function levels(): array
    {
        return [
            'level 1' => [1, 0, WeaponRarity::Common, 0],
            'level 4' => [4, 0, WeaponRarity::Common, 3],
            'level 5' => [5, 1, WeaponRarity::Common, 4],
            'level 10' => [10, 2, WeaponRarity::Common, 9],
            'level 11' => [11, 2, WeaponRarity::Uncommon, 0],
            'level 25' => [25, 5, WeaponRarity::Rare, 4],
            'level 31' => [31, 6, WeaponRarity::Epic, 0],
            'level 41' => [41, 8, WeaponRarity::Legendary, 0],
            'level 50' => [50, 10, WeaponRarity::Legendary, 9],
        ];
    }

    #[DataProvider('levels')]
    public function test_level_maps_to_upgrades_and_weapon_quality(int $level, int $partLevel, WeaponRarity $rarity, int $enhancement): void
    {
        $upgrades = RollEnemyShip::upgradesFor($level);

        $this->assertSame([$partLevel, $partLevel, $partLevel, $partLevel, $partLevel],
            [$upgrades->hull, $upgrades->armorPlating, $upgrades->rudder, $upgrades->sails, $upgrades->bulkheads]);
        $this->assertSame($rarity, RollEnemyShip::rarityFor($level));
        $this->assertSame($enhancement, RollEnemyShip::enhancementFor($level));
    }

    public function test_weapon_quality_never_drops_as_level_rises(): void
    {
        $previous = null;

        for ($level = 1; $level <= 50; $level++) {
            $current = [RollEnemyShip::upgradesFor($level)->hull, RollEnemyShip::rarityFor($level)->damageMultiplier()];

            if ($previous !== null) {
                $this->assertGreaterThanOrEqual($previous[0], $current[0]);
                $this->assertGreaterThanOrEqual($previous[1], $current[1]);
            }

            $previous = $current;
        }
    }

    public function test_it_rolls_a_complete_enemy_for_a_battle(): void
    {
        $action = new RollEnemyShip(new WeaponCatalog, new Randomizer(new Mt19937(5)));
        $battle = (new MissionCatalog)->find('black-current-battle');
        $ships = new ShipCatalog;
        $weapons = new WeaponCatalog;

        for ($i = 0; $i < 50; $i++) {
            $enemy = $action->execute($battle, ShipFaction::VioletCovenant);

            $this->assertSame(ShipFaction::VioletCovenant, $ships->find($enemy->designId)->faction);
            $this->assertGreaterThanOrEqual(21, $enemy->level);
            $this->assertLessThanOrEqual(25, $enemy->level);
            $this->assertSame(WeaponRarity::Rare, $weapons->find($enemy->weaponDesignId)?->rarity);
            $this->assertSame($enemy->level - 21, $enemy->weaponEnhancement);
            $this->assertSame(intdiv($enemy->level, 5), $enemy->upgrades->hull);
        }
    }

    public function test_starting_sea_enemies_carry_only_single_target_weapons(): void
    {
        $action = new RollEnemyShip(new WeaponCatalog, new Randomizer(new Mt19937(7)));
        $weapons = new WeaponCatalog;
        $rolled = fn (string $missionId) => array_unique(array_map(
            fn () => $weapons->find($action->execute((new MissionCatalog)->find($missionId), ShipFaction::RoyalLionArmada)->weaponDesignId)->type->id,
            range(1, 300),
        ));

        // The four single-target types, and nothing else, in the starting sea past its first subarea.
        $starting = $rolled('longwake-reach-battle');
        sort($starting);
        $this->assertSame(['heavy-cannon', 'long-gun', 'standard-cannon', 'twin-cannon'], $starting);

        // Every type from the second sea on.
        $this->assertCount(count($weapons->types()), $rolled('black-current-battle'));
    }

    public function test_first_subarea_enemies_carry_a_bare_standard_cannon(): void
    {
        $action = new RollEnemyShip(new WeaponCatalog, new Randomizer(new Mt19937(3)));
        $battle = (new MissionCatalog)->find('beacon-roads-battle');
        $weapons = new WeaponCatalog;

        for ($i = 0; $i < 100; $i++) {
            $enemy = $action->execute($battle, ShipFaction::RoyalLionArmada);
            $weapon = $weapons->find($enemy->weaponDesignId);

            $this->assertSame('standard-cannon', $weapon->type->id);
            $this->assertSame(WeaponRarity::Common, $weapon->rarity);
            $this->assertSame(0, $enemy->weaponEnhancement);
            $this->assertSame(0, $enemy->upgrades->hull);
            $this->assertLessThanOrEqual(5, $enemy->level);
        }
    }

    public function test_it_rejects_levels_below_one(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RollEnemyShip::rarityFor(0);
    }
}
