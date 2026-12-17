<?php

namespace App\Combat;

use App\Catalogs\CaptainSkillCatalog;
use App\Data\BossSkill;

/**
 * The client's view of a battle state: ships, turn order and what the active player ship may do. Shared by real battles
 * and the combat simulator, so both clients read the same shape.
 */
final readonly class BattleView
{
    public function __construct(
        private CombatEngine $engine,
        private CaptainSkillCatalog $skills,
    ) {}

    /** @return array<string, mixed> */
    public function present(BattleState $state): array
    {
        $active = $state->active();
        $playerTurn = $active?->side === Side::Player;

        return [
            'round' => $state->round,
            'maxRounds' => CombatEngine::MAX_ROUNDS,
            'activeCombatantId' => $active?->id,
            'queue' => $state->queue,
            'combatants' => array_values(array_map(fn (Combatant $combatant): array => $this->combatant($state, $combatant), $state->combatants)),
            'skills' => array_map(fn (string $id): array => [
                'id' => $id,
                'used' => in_array($id, $state->usedSkills['player'], true),
                // Why the active player ship cannot activate it now; null when it can.
                'blocker' => $playerTurn ? $this->engine->skillBlocker($state, $active, $this->skills->find($id)) : null,
            ], $state->loadouts['player']),
            // What the active player ship may do; null while no player ship is active.
            'controls' => $playerTurn ? [
                'attackTargets' => $this->engine->attackTargetsToSelect($state, $active),
                'canWait' => $this->engine->canWait($state),
                'skillUsedThisTurn' => $state->skillThisTurn,
            ] : null,
        ];
    }

    /** @return list<array<string, mixed>> The boss flagship's skills, in catalog order. */
    public function bossSkills(BattleState $state): array
    {
        return array_values(array_map(fn (BossSkill $skill): array => [
            'id' => $skill->id,
            'name' => $skill->name,
            'description' => $skill->description,
            'hullThreshold' => $skill->hullThreshold,
            'used' => in_array($skill->id, $state->usedSkills['enemy'], true),
        ], array_merge(...array_values($state->bossSkills))));
    }

    /** @return array<string, mixed> */
    private function combatant(BattleState $state, Combatant $combatant): array
    {
        return [
            ...$combatant->toArray(),
            'hull' => $state->hull[$combatant->id],
            'maxHull' => $combatant->stats->hullPoints,
            'defending' => in_array($combatant->id, $state->defending, true),
            'waited' => in_array($combatant->id, $state->waited, true),
            'effects' => array_map(fn (Effect $effect): array => [
                'skillId' => $effect->skillId,
                'modifiers' => $effect->modifiers,
                'turnsLeft' => $effect->turnsLeft,
            ], $state->effectsOn($combatant->id)),
            // Level-gap penalties on this ship's attacks against each opponent it trails; opponents without one are left out.
            'levelPenalties' => $this->levelPenalties($state, $combatant),
        ];
    }

    /** @return array<string, array{accuracy: int, damage: int}> */
    private function levelPenalties(BattleState $state, Combatant $attacker): array
    {
        $penalties = [];
        foreach ($state->combatants as $target) {
            if ($target->side === $attacker->side || LevelGap::excess($attacker->level, $target->level) === 0) {
                continue;
            }
            $penalties[$target->id] = [
                'accuracy' => LevelGap::accuracyPenalty($attacker->level, $target->level),
                'damage' => LevelGap::damagePenalty($attacker->level, $target->level),
            ];
        }

        return $penalties;
    }
}
