<?php

namespace App\Actions;

use App\Catalogs\PlayerProgressionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\Combatant;
use App\Combat\CombatWeapon;
use App\Combat\Side;
use App\Data\BossCombatant;
use App\Data\BossDefinition;
use App\Data\MasteryAllocations;
use App\Data\ShipTypeMastery;
use App\Data\ShipUpgrades;
use App\Enums\BossRole;
use App\Enums\ShipFaction;
use LogicException;

/**
 * Builds a boss's fixed fleet as enemy combatants: ships of the boss's faction (or a rival when the player shares it), drawn
 * with the boss's own sheet (boss-<boss id>-<type>), with the normal enemy part
 * upgrades for their level, then the flagship's hull, attack and defense multipliers, then the usual stat caps.
 */
final readonly class BuildBossFleet
{
    private const ESCORT_MASTERY_PER_STAT = 15;

    public function __construct(
        private ShipCatalog $ships = new ShipCatalog,
        private WeaponCatalog $weapons = new WeaponCatalog,
    ) {}

    /** @return list<Combatant> In formation order; the flagship is last. */
    public function execute(BossDefinition $boss, ShipFaction $playerFaction, int $levelBonus = 0, ?ShipUpgrades $upgrades = null, bool $applySeaMastery = true): array
    {
        return array_map(
            fn (BossCombatant $ship, int $index) => $this->combatant($boss, $ship, $index + 1, $playerFaction, $levelBonus, $upgrades, $applySeaMastery),
            $boss->combatants,
            array_keys($boss->combatants),
        );
    }

    private function combatant(BossDefinition $boss, BossCombatant $ship, int $position, ShipFaction $playerFaction, int $levelBonus, ?ShipUpgrades $upgrades, bool $applySeaMastery): Combatant
    {
        $faction = $boss->faction === $playerFaction ? $playerFaction->rivals()[0] : $boss->faction;
        $designId = $faction->value.'-'.$ship->shipType->value;
        $design = $this->ships->find($designId) ?? throw new LogicException("Unknown boss ship design [{$designId}].");
        $weapon = $this->weapons->find($ship->weaponDesignId) ?? throw new LogicException("Unknown boss weapon [{$ship->weaponDesignId}].");

        $level = max(PlayerProgressionCatalog::MIN_LEVEL, min(PlayerProgressionCatalog::MAX_LEVEL, $ship->level + $levelBonus));
        $stats = ($upgrades ?? RollEnemyShip::upgradesFor($level))->applyTo($design->type);
        if ($ship->role === BossRole::Flagship) {
            $stats = $stats->withFlagshipBonus($boss->hullPercent, $boss->attackPercent, $boss->defensePercent);
        }

        if ($applySeaMastery) {
            $points = $ship->role === BossRole::Flagship ? ShipTypeMastery::MAX_POINTS_PER_STAT : self::ESCORT_MASTERY_PER_STAT;
            $mastery = new MasteryAllocations(array_fill_keys(array_keys(MasteryAllocations::BONUS_PER_POINT), $points));
            $stats = $mastery->applyTo($stats);
        }

        return new Combatant(
            id: "e{$position}",
            side: Side::Enemy,
            position: $position,
            name: $ship->name,
            designId: $design->id,
            shipType: $design->type,
            level: $level,
            stats: Combatant::capped($stats),
            weapon: CombatWeapon::fromDesign($weapon, $ship->weaponEnhancement),
            role: $ship->role,
            sprite: "boss-{$boss->id}-{$design->type->value}",
        );
    }
}
