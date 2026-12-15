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

        for ($i = 0; $i < 200; $i++) {
            $fleet = $action->execute($battle, ShipFaction::Pirate);
            $sizes[count($fleet)] = true;

            foreach ($fleet as $enemy) {
                $this->assertInstanceOf(EnemyShip::class, $enemy);
                $this->assertSame(ShipFaction::Naval, $ships->find($enemy->designId)->faction);
                $this->assertGreaterThanOrEqual(31, $enemy->level);
                $this->assertLessThanOrEqual(35, $enemy->level);
            }
        }

        ksort($sizes);
        $this->assertSame([1, 2, 3], array_keys($sizes));
    }

    public function test_the_first_subarea_never_rolls_three_ships(): void
    {
        $action = new RollEnemyFleet(new Randomizer(new Mt19937(2)));
        $battle = (new MissionCatalog)->find('beacon-roads-battle');

        for ($i = 0; $i < 300; $i++) {
            $this->assertLessThanOrEqual(2, count($action->execute($battle, ShipFaction::Naval)));
        }
    }

    public function test_same_seed_rolls_the_same_fleet(): void
    {
        $battle = (new MissionCatalog)->find('the-uncharted-deep-battle');
        $roll = fn () => (new RollEnemyFleet(new Randomizer(new Mt19937(42))))->execute($battle, ShipFaction::Naval);

        $this->assertEquals($roll(), $roll());
    }

    public function test_boss_missions_have_no_random_fleet(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RollEnemyFleet)->execute((new MissionCatalog)->bossFor('lantern-sea'), ShipFaction::Naval);
    }
}
