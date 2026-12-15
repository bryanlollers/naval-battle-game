<?php

namespace App\Actions;

use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\Combatant;
use App\Combat\CombatWeapon;
use App\Combat\Side;
use App\Data\BossCombatant;
use App\Data\BossDefinition;
use App\Data\ShipStats;
use App\Enums\BossRole;
use App\Enums\ShipFaction;
use LogicException;

/**
 * Builds a boss's fixed fleet as enemy combatants: ships of the player's opposing faction with the normal enemy part
 * upgrades for their level, then the flagship's hull, attack and defense multipliers, then the usual stat caps.
 */
final readonly class BuildBossFleet
{
    public function __construct(
        private ShipCatalog $ships = new ShipCatalog,
        private WeaponCatalog $weapons = new WeaponCatalog,
    ) {}

    /** @return list<Combatant> In formation order; the flagship is last. */
    public function execute(BossDefinition $boss, ShipFaction $playerFaction): array
    {
        return array_map(
            fn (BossCombatant $ship, int $index) => $this->combatant($boss, $ship, $index + 1, $playerFaction),
            $boss->combatants,
            array_keys($boss->combatants),
        );
    }

    private function combatant(BossDefinition $boss, BossCombatant $ship, int $position, ShipFaction $playerFaction): Combatant
    {
        $designId = $playerFaction->opponent()->value.'-'.$ship->shipType->value;
        $design = $this->ships->find($designId) ?? throw new LogicException("Unknown boss ship design [{$designId}].");
        $weapon = $this->weapons->find($ship->weaponDesignId) ?? throw new LogicException("Unknown boss weapon [{$ship->weaponDesignId}].");

        $stats = RollEnemyShip::upgradesFor($ship->level)->applyTo($design->baseStats);
        if ($ship->role === BossRole::Flagship) {
            $stats = new ShipStats(...[
                ...get_object_vars($stats),
                'hullPoints' => self::scale($stats->hullPoints, $boss->hullPercent),
                'attack' => self::scale($stats->attack, $boss->attackPercent),
                'defense' => self::scale($stats->defense, $boss->defensePercent),
            ]);
        }

        return new Combatant(
            id: "e{$position}",
            side: Side::Enemy,
            position: $position,
            name: $ship->name,
            designId: $design->id,
            shipType: $design->type,
            level: $ship->level,
            stats: Combatant::capped($stats),
            weapon: CombatWeapon::fromDesign($weapon, $ship->weaponEnhancement),
            role: $ship->role,
        );
    }

    private static function scale(int $value, int $percent): int
    {
        return (int) round($value * $percent / 100, 0, PHP_ROUND_HALF_UP);
    }
}
