<?php

namespace App\Actions;

use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Data\BossSkill;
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
    public function execute(Player $lockedPlayer, ?int $fleetId, array $combatants, array $playerSkills, array $bossSkills, string $missionId, array $enemySkills = []): Battle
    {
        [$state, $events] = $this->engine->start($combatants, ['player' => $playerSkills, 'enemy' => $enemySkills], $bossSkills);
        $resolved = $this->engine->resolveEnemyTurns($state);

        $battle = $lockedPlayer->battles()->create([
            'active_player_id' => $lockedPlayer->id,
            'fleet_id' => $fleetId,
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
                'snapshot' => $combatant->toArray(),
                'hull' => $combatant->stats->hullPoints,
            ]);
        }

        $this->record->execute($battle, $state, $events, $resolved);

        return $battle->refresh();
    }
}
