<?php

namespace App\Actions;

use App\Catalogs\BossCatalog;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\BattleState;
use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Combat\CombatEvent;
use App\Combat\Side;
use App\Data\ShipUpgrades;
use App\Enums\ShipPart;
use Illuminate\Validation\ValidationException;

/**
 * Starts a combat simulator battle from a configuration, with the same engine, enemy AI and boss fleets as real battles.
 * Nothing is stored: the caller keeps the state.
 */
final readonly class StartSimulatedBattle
{
    public function __construct(
        private CombatEngine $engine,
        private ShipCatalog $ships,
        private WeaponCatalog $weapons,
        private BossCatalog $bosses,
        private BuildBossFleet $buildBossFleet,
        private CaptainSkillCatalog $skills,
    ) {}

    /**
     * @param  list<array{name: string, designId: string, weaponId: string, enhancement: int, level: int, upgrades: array<string, int>}>  $player
     * @param  list<array{name: string, designId: string, weaponId: string, enhancement: int, level: int, upgrades: array<string, int>}>  $enemy  Ignored when a boss is given.
     * @param  list<string>  $skillIds  The player fleet's universal loadout.
     * @param  string|null  $factionSkillId  A faction-exclusive skill to test; grants no player entitlement.
     * @return array{BattleState, list<CombatEvent>} The state after any opening enemy turns, and every event so far.
     */
    public function execute(array $player, array $enemy, ?string $bossId, array $skillIds, ?string $factionSkillId = null): array
    {
        foreach ($skillIds as $index => $skillId) {
            if ($this->skills->find($skillId)?->isExclusive() === true) {
                throw ValidationException::withMessages(["skillIds.{$index}" => 'Faction skills go in the faction skill slot.']);
            }
        }

        if ($factionSkillId !== null) {
            if ($this->skills->find($factionSkillId)?->isExclusive() !== true) {
                throw ValidationException::withMessages(['factionSkillId' => 'Unknown faction skill.']);
            }

            $skillIds = [$factionSkillId, ...$skillIds];
        }

        $combatants = array_map(fn (array $ship, int $index) => $this->combatant($ship, Side::Player, $index + 1), $player, array_keys($player));
        $bossSkills = [];

        if ($bossId !== null) {
            $boss = $this->bosses->find($bossId) ?? throw ValidationException::withMessages(['bossId' => 'Unknown boss.']);
            $faction = $this->ships->find($player[0]['designId'])->faction;
            $fleet = $this->buildBossFleet->execute($boss, $faction);
            $bossSkills = [end($fleet)->id => $boss->skills];
            array_push($combatants, ...$fleet);
        } else {
            foreach ($enemy as $index => $ship) {
                $combatants[] = $this->combatant($ship, Side::Enemy, $index + 1);
            }
        }

        [$state, $events] = $this->engine->start($combatants, ['player' => $skillIds], $bossSkills);
        foreach ($this->engine->resolveEnemyTurns($state) as $resolved) {
            array_push($events, ...$resolved->events);
        }

        return [$state, $events];
    }

    /**
     * One configured ship as it enters battle: upgrades applied and stats capped, the weapon at its enhancement.
     *
     * @param  array{name: string, designId: string, weaponId: string, enhancement: int, level: int, upgrades: array<string, int>}  $ship
     */
    public function combatant(array $ship, Side $side, int $position): Combatant
    {
        $field = "{$side->value}.".($position - 1);
        $design = $this->ships->find($ship['designId']) ?? throw ValidationException::withMessages(["{$field}.designId" => 'Unknown ship design.']);
        $weapon = $this->weapons->find($ship['weaponId']) ?? throw ValidationException::withMessages(["{$field}.weaponId" => 'Unknown weapon design.']);
        $levels = array_map(fn (ShipPart $part) => $ship['upgrades'][$part->value] ?? 0, ShipPart::cases());

        return Combatant::fromShip(
            id: ($side === Side::Player ? 'p' : 'e').$position,
            side: $side,
            position: $position,
            name: $ship['name'],
            design: $design,
            upgrades: new ShipUpgrades(...$levels),
            weapon: $weapon,
            enhancement: $ship['enhancement'],
            level: $ship['level'],
        );
    }
}
