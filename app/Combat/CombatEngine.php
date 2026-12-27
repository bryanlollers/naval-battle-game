<?php

namespace App\Combat;

use App\Catalogs\CaptainSkillCatalog;
use App\Data\CaptainSkill;
use App\Enums\SkillModifier;
use App\Enums\WeaponTargeting;
use InvalidArgumentException;
use Random\Randomizer;

/**
 * Server-authoritative combat rules (references/plans/COMBAT_ENGINE_PLAN.md). Framework independent: it resolves actions
 * against a BattleState, mutates it, and returns the ordered events. Invalid actions throw before any state changes.
 */
final class CombatEngine
{
    /** Bump when a rule change would resolve a stored battle differently. */
    public const RULES_VERSION = 3;

    public const ENEMY_SKILL_ROUND = 3;

    /** Round 50 resolves normally; no victor at its end is a player loss. */
    public const MAX_ROUNDS = 50;

    /** Share of incoming damage a defending ship avoids until the next round starts, in percent. */
    public const DEFEND_REDUCTION_PERCENT = 30;

    /** Hit chance bounds, in percent. */
    public const MIN_HIT_CHANCE = 10;

    public const MAX_HIT_CHANCE = 95;

    private CombatEventLog $log;

    private DamageResolver $damage;

    private SkillResolver $skillResolver;

    public function __construct(
        private CaptainSkillCatalog $skills = new CaptainSkillCatalog,
        private Randomizer $randomizer = new Randomizer,
        private ?EnemyAi $enemyAi = null,
    ) {
        $this->log = new CombatEventLog;
        $this->damage = new DamageResolver($randomizer, $this->log);
        $this->skillResolver = new SkillResolver($skills, $this->log);
    }

    /**
     * @param  list<Combatant>  $combatants
     * @param  array{player?: list<string>, enemy?: list<string>}  $loadouts  Skill ids per side.
     * @param  array<string, list<BossSkill>>  $bossSkills  Boss skills by the flagship's combatant id.
     * @return array{BattleState, list<CombatEvent>}
     */
    public function start(array $combatants, array $loadouts = [], array $bossSkills = [], array $initialHull = []): array
    {
        usort($combatants, fn (Combatant $a, Combatant $b) => [$a->side !== Side::Player, $a->position] <=> [$b->side !== Side::Player, $b->position]);

        $byId = [];
        foreach ($combatants as $combatant) {
            if (isset($byId[$combatant->id])) {
                throw new InvalidArgumentException("Duplicate combatant [{$combatant->id}].");
            }
            $byId[$combatant->id] = $combatant;
        }

        $sides = ['player' => [], 'enemy' => []];
        foreach (Side::cases() as $side) {
            $ids = array_values(array_unique($loadouts[$side->value] ?? []));
            foreach ($ids as $id) {
                if ($this->skills->find($id) === null) {
                    throw new InvalidArgumentException("Unknown skill [{$id}].");
                }
            }
            $sides[$side->value] = $ids;
        }

        $state = new BattleState(
            combatants: $byId,
            hull: array_map(fn (Combatant $c) => $this->initialHull($c, $initialHull), $byId),
            loadouts: $sides,
            bossSkills: $bossSkills,
        );

        foreach ($bossSkills as $id => $skills) {
            if (($byId[$id] ?? null)?->side !== Side::Enemy) {
                throw new InvalidArgumentException("Boss skills need an enemy flagship, not [{$id}].");
            }
        }

        foreach (Side::cases() as $side) {
            if ($state->surviving($side) === []) {
                throw new InvalidArgumentException("A battle needs at least one {$side->value} ship.");
            }
        }

        $this->log->clear();
        $this->log->emit(CombatEventType::BattleStarted, [
            'combatants' => array_values(array_map(fn (Combatant $c) => $c->toArray(), $byId)),
            'loadouts' => $sides,
            'maxRounds' => self::MAX_ROUNDS,
            'hull' => $state->hull,
        ]);
        $this->startRound($state);

        return [$state, $this->log->flush()];
    }

    private function initialHull(Combatant $combatant, array $initialHull): int
    {
        if (! array_key_exists($combatant->id, $initialHull)) {
            return $combatant->stats->hullPoints;
        }

        $hull = $initialHull[$combatant->id];
        if ($hull < 1 || $hull > $combatant->stats->hullPoints) {
            throw new InvalidArgumentException("Combatant [{$combatant->id}] starting hull must be between 1 and its maximum.");
        }

        return $hull;
    }

    /**
     * Resolve one player action, then every enemy turn until the player's next turn or the end of the battle.
     *
     * @return list<ResolvedAction> The player's action first, then each enemy action.
     */
    public function submit(BattleState $state, CombatAction $action): array
    {
        if (! $state->isOver() && $action->type !== ActionType::Escape && $state->active()?->side !== Side::Player) {
            throw new InvalidCombatAction('It is not the player\'s turn.');
        }

        $actor = $action->type === ActionType::Escape ? null : $state->active()?->id;
        $resolved = new ResolvedAction($action, Side::Player, $actor, $this->act($state, $action));

        return [$resolved, ...$this->resolveEnemyTurns($state)];
    }

    /**
     * Resolve one action for the active combatant (or a player escape).
     *
     * @return list<CombatEvent>
     */
    public function act(BattleState $state, CombatAction $action): array
    {
        if ($state->isOver()) {
            throw new InvalidCombatAction('The battle is over.');
        }

        $this->log->clear();
        $actor = $state->active();

        match ($action->type) {
            ActionType::Escape => $this->finish($state, BattleOutcome::Escaped),
            ActionType::Attack => $this->attack($state, $actor, $action->targets),
            ActionType::Defend => $this->defend($state, $actor),
            ActionType::Wait => $this->wait($state, $actor),
            ActionType::Skill => $this->skillResolver->activate($state, $actor, $action->skillId, $action->targets),
        };

        return $this->log->flush();
    }

    /**
     * Play enemy turns until a player ship is active or the battle ends.
     *
     * @return list<ResolvedAction>
     */
    public function resolveEnemyTurns(BattleState $state): array
    {
        $ai = $this->enemyAi ??= new EnemyAi($this, $this->randomizer);
        $resolved = [];

        while (! $state->isOver() && $state->active()?->side === Side::Enemy) {
            $actor = $state->active()->id;
            $this->log->clear();
            $this->skillResolver->activateBossSkill($state, $state->active());
            $this->skillResolver->activateEnemySkill($state, $state->active());
            $skillEvents = $this->log->flush();
            $action = $ai->choose($state);
            $resolved[] = new ResolvedAction($action, Side::Enemy, $actor, [...$skillEvents, ...$this->act($state, $action)]);
        }

        return $resolved;
    }

    /** How many enemies the actor selects to Attack: 0 when the weapon chooses its own targets. */
    public function attackTargetsToSelect(BattleState $state, Combatant $actor): int
    {
        $weapon = $actor->weapon;

        return match ($weapon->targeting) {
            WeaponTargeting::SingleTarget => 1,
            WeaponTargeting::DistinctTargets => min($weapon->count ?? 1, count($state->surviving($actor->side->opponent()))),
            WeaponTargeting::RandomTargets => $state->isFocused($actor->id) ? 1 : 0,
            WeaponTargeting::AllEnemies => 0,
        };
    }

    public function skillBlocker(BattleState $state, Combatant $actor, CaptainSkill $skill): ?string
    {
        return $this->skillResolver->blocker($state, $actor, $skill);
    }

    /** A ship may Wait once per round, not as the last ship to act, and not after activating a skill this turn. */
    public function canWait(BattleState $state): bool
    {
        return count($state->queue) > 1 && ! in_array($state->queue[0], $state->waited, true) && ! $state->skillThisTurn;
    }

    /** @param  list<string>  $targets */
    private function attack(BattleState $state, Combatant $actor, array $targets): void
    {
        $state->assertTargets($actor, $targets, $this->attackTargetsToSelect($state, $actor));

        $this->log->emit(CombatEventType::AttackStarted, ['attacker' => $actor->id, 'weapon' => $actor->weapon->designId, 'targets' => $targets]);
        $this->damage->fire($state, $actor, $targets, 100, null);

        // Rapid Reload: a follow-up volley along the weapon's normal targeting, at reduced damage.
        foreach ($state->effectsOn($actor->id) as $effect) {
            $percent = $effect->modifier(SkillModifier::FollowUpVolley);
            if ($percent > 0 && $state->surviving($actor->side->opponent()) !== []) {
                $this->log->emit(CombatEventType::AttackStarted, [
                    'attacker' => $actor->id, 'weapon' => $actor->weapon->designId, 'targets' => $targets,
                    'skill' => $effect->skillId, 'damagePercent' => $percent,
                ]);
                $this->damage->fire($state, $actor, $targets, $percent, $effect->skillId);
            }
        }

        // Attack buffs are consumed only by Attack.
        $this->expireEffects($state, fn (Effect $effect) => $effect->combatantId === $actor->id && $effect->untilAttack(), 'consumed');
        $this->endTurn($state, $actor);
    }

    private function defend(BattleState $state, Combatant $actor): void
    {
        $state->defending[] = $actor->id;
        $this->log->emit(CombatEventType::ShipDefended, ['combatant' => $actor->id, 'reductionPercent' => self::DEFEND_REDUCTION_PERCENT]);
        $this->endTurn($state, $actor);
    }

    private function wait(BattleState $state, Combatant $actor): void
    {
        if (! $this->canWait($state)) {
            throw new InvalidCombatAction('This ship cannot wait now.');
        }

        array_shift($state->queue);
        $state->queue[] = $actor->id;
        $state->waited[] = $actor->id;
        $this->log->emit(CombatEventType::ShipWaited, ['combatant' => $actor->id]);
        $this->log->emit(CombatEventType::TurnStarted, ['combatant' => $state->queue[0], 'round' => $state->round]);
    }

    /** Attack and Defend complete the actor's turn: its timed effects lose a turn, then the next combatant acts. */
    private function endTurn(BattleState $state, Combatant $actor): void
    {
        $ticked = [];
        foreach ($state->effects as $effect) {
            $ticked[] = $effect->combatantId === $actor->id && ! $effect->untilAttack()
                ? new Effect($effect->combatantId, $effect->skillId, $effect->modifiers, $effect->turnsLeft - 1)
                : $effect;
        }
        $state->effects = $ticked;
        $this->expireEffects($state, fn (Effect $effect) => $effect->turnsLeft === 0, 'expired');

        $state->skillThisTurn = false;
        $state->queue = array_values(array_diff($state->queue, [$actor->id]));
        $this->log->emit(CombatEventType::TurnEnded, ['combatant' => $actor->id]);

        if ($state->surviving(Side::Enemy) === []) {
            $this->finish($state, BattleOutcome::Victory);
        } elseif ($state->surviving(Side::Player) === []) {
            $this->finish($state, BattleOutcome::Defeat);
        } elseif ($state->queue === []) {
            if ($state->round >= self::MAX_ROUNDS) {
                $this->finish($state, BattleOutcome::RoundLimit);
            } else {
                $state->round++;
                $this->startRound($state);
            }
        } else {
            $this->log->emit(CombatEventType::TurnStarted, ['combatant' => $state->queue[0], 'round' => $state->round]);
        }
    }

    /**
     * Initiative: surviving ships by speed (with speed effects), fastest first; ties go to the player fleet, then
     * formation order.
     */
    private function startRound(BattleState $state): void
    {
        $order = [...$state->surviving(Side::Player), ...$state->surviving(Side::Enemy)];
        $speed = fn (Combatant $c) => $c->stats->speed * max(0, 100 + $state->modifier($c->id, SkillModifier::Speed));
        usort($order, fn (Combatant $a, Combatant $b) => $speed($b) <=> $speed($a));

        $state->queue = array_map(fn (Combatant $c) => $c->id, $order);
        $state->defendedLastRound = $state->round === 1 ? [] : $state->defending;
        $state->defending = [];
        $state->waited = [];
        $this->log->emit(CombatEventType::RoundStarted, ['round' => $state->round, 'queue' => $state->queue]);
        $this->log->emit(CombatEventType::TurnStarted, ['combatant' => $state->queue[0], 'round' => $state->round]);
    }

    private function finish(BattleState $state, BattleOutcome $outcome): void
    {
        $state->outcome = $outcome;
        $state->queue = [];
        $state->defending = [];
        $state->effects = [];
        $state->skillThisTurn = false;
        $this->log->emit(CombatEventType::BattleEnded, ['outcome' => $outcome->value, 'round' => $state->round, 'hull' => $state->hull]);
    }

    /** @param  callable(Effect): bool  $expires */
    private function expireEffects(BattleState $state, callable $expires, string $reason): void
    {
        $kept = [];
        foreach ($state->effects as $effect) {
            if ($expires($effect)) {
                $this->log->emit(CombatEventType::EffectExpired, ['target' => $effect->combatantId, 'skill' => $effect->skillId, 'reason' => $reason]);
            } else {
                $kept[] = $effect;
            }
        }
        $state->effects = $kept;
    }
}
