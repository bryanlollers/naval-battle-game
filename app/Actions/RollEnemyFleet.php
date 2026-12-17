<?php

namespace App\Actions;

use App\Data\EnemyShip;
use App\Data\MissionDefinition;
use App\Enums\ShipFaction;
use Random\Randomizer;

/**
 * Rolls the enemy fleet for a battle mission: one enemy faction for the whole fleet (rarely the Dreadtide Legion fleet, otherwise
 * one of the player's rivals), a fleet size from
 * the subarea's weights, then one enemy ship per slot. Ships are rolled independently, so one fleet can mix types and levels.
 */
final readonly class RollEnemyFleet
{
    /** Percent chance that a battle mission's enemy fleet is the Dreadtide Legion fleet instead of a rival faction. */
    public const DREADTIDE_PERCENT = 1;

    private RollEnemyShip $rollShip;

    public function __construct(private Randomizer $randomizer = new Randomizer, ?RollEnemyShip $rollShip = null)
    {
        $this->rollShip = $rollShip ?? new RollEnemyShip(randomizer: $randomizer);
    }

    /** @return list<EnemyShip> Fleet order, which decides formation placement. */
    public function execute(MissionDefinition $mission, ShipFaction $playerFaction): array
    {
        $enemyFaction = $this->rollFaction($playerFaction);
        $size = $mission->rollEnemyFleetSize($this->randomizer);

        return array_map(fn () => $this->rollShip->execute($mission, $enemyFaction), range(1, $size));
    }

    private function rollFaction(ShipFaction $playerFaction): ShipFaction
    {
        if ($this->randomizer->getInt(1, 100) <= self::DREADTIDE_PERCENT) {
            return ShipFaction::DreadtideLegion;
        }

        $rivals = $playerFaction->rivals();

        return $rivals[$this->randomizer->getInt(0, count($rivals) - 1)];
    }
}
