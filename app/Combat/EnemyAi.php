<?php

namespace App\Combat;

use App\Actions\SelectEnemyTargets;
use App\Data\TargetCandidate;
use App\Enums\SkillModifier;
use App\Enums\WeaponTargeting;
use Random\Randomizer;

/**
 * Rule-based enemy decisions: a badly damaged enemy sometimes Defends, but never two rounds running; otherwise it
 * Attacks with weighted target selection.
 */
final class EnemyAi
{
    /** An enemy at or below this share of its hull may defend. Provisional balancing value, in percent. */
    public const DEFEND_HULL_PERCENT = 30;

    /** Chance a badly damaged enemy defends instead of attacking. Provisional balancing value, in percent. */
    public const DEFEND_CHANCE_PERCENT = 35;

    private SelectEnemyTargets $targeting;

    public function __construct(private CombatEngine $engine, private Randomizer $randomizer = new Randomizer)
    {
        $this->targeting = new SelectEnemyTargets($randomizer);
    }

    public function choose(BattleState $state): CombatAction
    {
        $actor = $state->active();

        if ($this->defends($state, $actor)) {
            return CombatAction::defend();
        }

        $needed = $this->engine->attackTargetsToSelect($state, $actor);
        if ($needed === 0) {
            return CombatAction::attack();
        }

        $candidates = array_map(fn (Combatant $c) => new TargetCandidate(
            $c->id,
            $state->hull[$c->id],
            $c->stats->hullPoints,
            max(0, $c->stats->evasion + $this->engine->modifier($state, $c->id, SkillModifier::Evasion)),
        ), $state->surviving($actor->side->opponent()));

        // Single-target and focused weapons pick one weighted target; distinct weapons pick several.
        $targeting = $actor->weapon->targeting === WeaponTargeting::DistinctTargets ? WeaponTargeting::DistinctTargets : WeaponTargeting::SingleTarget;

        return CombatAction::attack(array_slice($this->targeting->execute($targeting, $needed, $candidates), 0, $needed));
    }

    private function defends(BattleState $state, Combatant $actor): bool
    {
        // A flagship with a follow-up volley ready this turn presses the attack.
        if ($this->engine->modifier($state, $actor->id, SkillModifier::FollowUpVolley) > 0) {
            return false;
        }

        $badlyDamaged = $actor->stats->hullPoints * self::DEFEND_HULL_PERCENT >= $state->hull[$actor->id] * 100;

        return $badlyDamaged
            && ! in_array($actor->id, $state->defendedLastRound, true)
            && $this->randomizer->getInt(1, 100) <= self::DEFEND_CHANCE_PERCENT;
    }
}
