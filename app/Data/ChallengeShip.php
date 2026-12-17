<?php

namespace App\Data;

use App\Enums\BossRole;
use App\Enums\ShipType;

/** One preset ship of a Faction Challenge fleet: its loadout, and its name and place in the fleet. */
final readonly class ChallengeShip
{
    public function __construct(
        public string $name,
        public BossRole $role,
        public ShipType $shipType,
        public EnemyShip $loadout,
    ) {}
}
