<?php

namespace App\Actions;

use App\Catalogs\BossCatalog;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\ShipCatalog;
use App\Combat\BattleState;
use App\Combat\CombatEngine;
use App\Combat\CombatEvent;
use App\Combat\Side;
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
        private BuildSimulatedCombatant $buildCombatant,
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

        $combatants = array_map(fn (array $ship, int $index) => $this->buildCombatant->execute($ship, Side::Player, $index + 1), $player, array_keys($player));
        $bossSkills = [];

        if ($bossId !== null) {
            $boss = $this->bosses->find($bossId) ?? throw ValidationException::withMessages(['bossId' => 'Unknown boss.']);
            $faction = $this->ships->find($player[0]['designId'])->faction;
            $fleet = $this->buildBossFleet->execute($boss, $faction);
            $bossSkills = [end($fleet)->id => $boss->skills];
            array_push($combatants, ...$fleet);
        } else {
            foreach ($enemy as $index => $ship) {
                $combatants[] = $this->buildCombatant->execute($ship, Side::Enemy, $index + 1);
            }
        }

        [$state, $events] = $this->engine->start($combatants, ['player' => $skillIds], $bossSkills);
        foreach ($this->engine->resolveEnemyTurns($state) as $resolved) {
            array_push($events, ...$resolved->events);
        }

        return [$state, $events];
    }
}
