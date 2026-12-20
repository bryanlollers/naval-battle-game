<?php

namespace App\Actions;

use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\Combatant;
use App\Combat\CombatWeapon;
use App\Combat\Side;
use App\Data\ChallengeDefinition;
use App\Data\ChallengeShip;
use App\Data\MasteryAllocations;
use LogicException;

/**
 * Builds a Faction Challenge's preset fleet as enemy combatants: each ship with its own upgrades and weapon, the flagship
 * with the challenge's hull, attack and defense multipliers, then the usual stat caps. The fleet always sails under the
 * captain's faction, even against a player of the same faction.
 */
final readonly class BuildChallengeFleet
{
    public function __construct(
        private ShipCatalog $ships = new ShipCatalog,
        private WeaponCatalog $weapons = new WeaponCatalog,
    ) {}

    /** @return list<Combatant> In formation order; the flagship is last. */
    public function execute(ChallengeDefinition $challenge, int $escortsRemoved = 0, MasteryAllocations $mastery = new MasteryAllocations): array
    {
        $ships = array_slice($challenge->ships, $escortsRemoved);

        return array_map(
            fn (ChallengeShip $ship, int $index) => $this->combatant($challenge, $ship, $index + 1, $mastery),
            $ships,
            array_keys($ships),
        );
    }

    private function combatant(ChallengeDefinition $challenge, ChallengeShip $ship, int $position, MasteryAllocations $mastery): Combatant
    {
        $loadout = $ship->loadout;
        $design = $this->ships->find($loadout->designId) ?? throw new LogicException("Unknown challenge ship design [{$loadout->designId}].");
        $weapon = $this->weapons->find($loadout->weaponDesignId) ?? throw new LogicException("Unknown challenge weapon [{$loadout->weaponDesignId}].");

        $stats = $loadout->upgrades->applyTo($design->type);
        if ($ship === $challenge->flagship()) {
            $stats = $stats->withFlagshipBonus($challenge->hullPercent, $challenge->attackPercent, $challenge->defensePercent);
        }

        return new Combatant(
            id: "e{$position}",
            side: Side::Enemy,
            position: $position,
            name: $ship->name,
            designId: $design->id,
            shipType: $design->type,
            level: $loadout->level,
            stats: Combatant::capped($mastery->applyTo($stats)),
            weapon: CombatWeapon::fromDesign($weapon, $loadout->weaponEnhancement),
            role: $ship->role,
        );
    }
}
