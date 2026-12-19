<?php

namespace App\Actions;

use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Data\BossSkill;
use App\Data\ExpeditionBattleContext;
use App\Models\Battle;
use App\Models\Player;

/**
 * Starts the engine with the given combatants and persists the battle, its snapshotted combatants and the opening
 * enemy turns. Runs inside the caller's transaction, with the player locked.
 */
final readonly class BeginBattle
{
    public function __construct(
        private CombatEngine $engine,
        private RecordBattleProgress $record,
    ) {}

    /**
     * @param  list<Combatant>  $combatants  Both fleets, at full hull.
     * @param  list<string>  $playerSkills  Skill ids the player may activate.
     * @param  array<string, list<BossSkill>>  $bossSkills  Boss skills by the flagship's combatant id.
     */
    public function execute(Player $lockedPlayer, ?int $fleetId, array $combatants, array $playerSkills, array $bossSkills, string $missionId, array $enemySkills = [], ?ExpeditionBattleContext $expedition = null): Battle
    {
        [$state, $events] = $this->engine->start($combatants, ['player' => $playerSkills, 'enemy' => $enemySkills], $bossSkills, $expedition?->initialHull ?? []);
        $resolved = $this->engine->resolveEnemyTurns($state);

        $battle = $lockedPlayer->battles()->create([
            'active_player_id' => $lockedPlayer->id,
            'fleet_id' => $fleetId,
            'expedition_id' => $expedition?->expeditionId,
            'expedition_node_id' => $expedition?->nodeId,
            'mission_id' => $missionId,
            'rules_version' => CombatEngine::RULES_VERSION,
            'version' => 0,
            'state' => $state->toArray(),
        ]);

        foreach ($state->combatants as $combatant) {
            $battle->combatants()->create([
                'combatant_key' => $combatant->id,
                'side' => $combatant->side,
                'position' => $combatant->position,
                'owned_ship_id' => $combatant->shipId,
                'expedition_ship_id' => $expedition?->shipIds[$combatant->id] ?? null,
                'snapshot' => $combatant->toArray(),
                'hull' => $state->hull[$combatant->id],
            ]);
        }

        $this->record->execute($battle, $state, $events, $resolved);

        return $battle->refresh();
    }
}
