<?php

namespace Tests\Unit;

use App\Actions\RollEnemyFleet;
use App\Catalogs\MissionCatalog;
use App\Catalogs\ShipCatalog;
use App\Data\EnemyShip;
use App\Enums\ShipFaction;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class RollEnemyFleetTest extends TestCase
{
    public function test_it_rolls_a_fleet_of_opposing_ships_within_the_subarea(): void
    {
        $action = new RollEnemyFleet(new Randomizer(new Mt19937(13)));
        $battle = (new MissionCatalog)->find('squall-line-battle');
        $ships = new ShipCatalog;
        $sizes = [];
        $rolled = [];

        for ($i = 0; $i < 200; $i++) {
            $fleet = $action->execute($battle, ShipFaction::CrimsonCorsairs);
            $sizes[count($fleet)] = true;

            $factions = array_unique(array_map(fn (EnemyShip $enemy) => $ships->find($enemy->designId)->faction->value, $fleet));
            $this->assertCount(1, $factions, 'A fleet sails under one faction.');
            $rolled[$factions[0]] = true;

            foreach ($fleet as $enemy) {
                $this->assertInstanceOf(EnemyShip::class, $enemy);
                $this->assertContains($ships->find($enemy->designId)->faction, [...ShipFaction::CrimsonCorsairs->rivals(), ShipFaction::DreadtideLegion]);
                $this->assertGreaterThanOrEqual(31, $enemy->level);
                $this->assertLessThanOrEqual(35, $enemy->level);
            }
        }

        ksort($sizes);
        $this->assertSame([1, 2, 3], array_keys($sizes));
        unset($rolled[ShipFaction::DreadtideLegion->value]);
        $this->assertCount(5, $rolled, 'Every rival faction is rolled.');
    }

    public function test_the_dreadtide_fleet_is_rare(): void
    {
        $action = new RollEnemyFleet(new Randomizer(new Mt19937(7)));
        $battle = (new MissionCatalog)->find('squall-line-battle');
        $ships = new ShipCatalog;
        $dreadtides = 0;

        for ($i = 0; $i < 2000; $i++) {
            $fleet = $action->execute($battle, ShipFaction::CrimsonCorsairs);
            $dreadtides += (int) ($ships->find($fleet[0]->designId)->faction === ShipFaction::DreadtideLegion);
        }

        $this->assertGreaterThan(0, $dreadtides, 'The Dreadtide Legion fleet is rolled.');
        $this->assertLessThan(60, $dreadtides, 'The Dreadtide Legion fleet is rolled about 1% of the time.');
    }

    public function test_the_first_subarea_never_rolls_three_ships(): void
    {
        $action = new RollEnemyFleet(new Randomizer(new Mt19937(2)));
        $battle = (new MissionCatalog)->find('beacon-roads-battle');

        for ($i = 0; $i < 300; $i++) {
            $this->assertLessThanOrEqual(2, count($action->execute($battle, ShipFaction::RoyalLionArmada)));
        }
    }

    public function test_same_seed_rolls_the_same_fleet(): void
    {
        $battle = (new MissionCatalog)->find('the-uncharted-deep-battle');
        $roll = fn () => (new RollEnemyFleet(new Randomizer(new Mt19937(42))))->execute($battle, ShipFaction::RoyalLionArmada);

        $this->assertEquals($roll(), $roll());
    }

    public function test_boss_missions_have_no_random_fleet(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RollEnemyFleet)->execute((new MissionCatalog)->bossFor('lantern-sea'), ShipFaction::RoyalLionArmada);
    }
}
