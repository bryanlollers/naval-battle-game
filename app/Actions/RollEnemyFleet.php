<?php

namespace App\Actions;

use App\Data\EnemyShip;
use App\Data\MissionDefinition;
use App\Enums\ShipFaction;
use Random\Randomizer;

/**
 * Rolls the enemy fleet for a battle mission: a fleet size from the subarea's weights, then one enemy ship per slot.
 * Ships are rolled independently, so one fleet can mix types and levels.
 */
final readonly class RollEnemyFleet
{
    private RollEnemyShip $rollShip;

    public function __construct(private Randomizer $randomizer = new Randomizer, ?RollEnemyShip $rollShip = null)
    {
        $this->rollShip = $rollShip ?? new RollEnemyShip(randomizer: $randomizer);
    }

    /** @return list<EnemyShip> Fleet order, which decides formation placement. */
    public function execute(MissionDefinition $mission, ShipFaction $playerFaction): array
    {
        $size = $mission->rollEnemyFleetSize($this->randomizer);

        return array_map(fn () => $this->rollShip->execute($mission, $playerFaction), range(1, $size));
    }
}
