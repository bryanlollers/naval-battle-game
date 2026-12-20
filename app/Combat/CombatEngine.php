<?php

namespace App\Combat;

use App\Catalogs\CaptainSkillCatalog;
use App\Data\BossSkill;
use App\Data\CaptainSkill;
use App\Enums\SkillModifier;
use App\Enums\SkillTarget;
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

    /** @var list<CombatEvent> */
    private array $events = [];

    public function __construct(
        private CaptainSkillCatalog $skills = new CaptainSkillCatalog,
        private Randomizer $randomizer = new Randomizer,
        private ?EnemyAi $enemyAi = null,
    ) {}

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

        $this->events = [];
        $this->emit(CombatEventType::BattleStarted, [
            'combatants' => array_values(array_map(fn (Combatant $c) => $c->toArray(), $byId)),
            'loadouts' => $sides,
            'maxRounds' => self::MAX_ROUNDS,
            'hull' => $state->hull,
        ]);
        $this->startRound($state);

        return [$state, $this->flush()];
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

        $this->events = [];
        $actor = $state->active();

        match ($action->type) {
            ActionType::Escape => $this->finish($state, BattleOutcome::Escaped),
            ActionType::Attack => $this->attack($state, $actor, $action->targets),
            ActionType::Defend => $this->defend($state, $actor),
            ActionType::Wait => $this->wait($state, $actor),
            ActionType::Skill => $this->activateSkill($state, $actor, $action->skillId, $action->targets),
        };

        return $this->flush();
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
            // A flagship's boss skill activates at the start of its turn, before it chooses its action.
            $skillEvents = [...$this->activateBossSkill($state, $state->active()), ...$this->activateEnemySkill($state, $state->active())];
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
            WeaponTargeting::RandomTargets => $this->focused($state, $actor) ? 1 : 0,
            WeaponTargeting::AllEnemies => 0,
        };
    }

    /** Why the actor cannot activate the skill now, or null when it can (targets aside). */
    public function skillBlocker(BattleState $state, Combatant $actor, CaptainSkill $skill): ?string
    {
        $side = $actor->side->value;

        return match (true) {
            ! in_array($skill->id, $state->loadouts[$side], true) => "{$skill->name} is not in the active loadout.",
            in_array($skill->id, $state->usedSkills[$side], true) => "{$skill->name} has been used this battle.",
            $state->skillThisTurn => 'A skill has already been used this turn.',
            $skill->maxHullPercent !== null && $actor->stats->hullPoints * $skill->maxHullPercent < $state->hull[$actor->id] * 100 => "{$skill->name} needs hull at or below {$skill->maxHullPercent}%.",
            $skill->requiredTargeting !== null && $actor->weapon->targeting !== $skill->requiredTargeting => "{$skill->name} needs a {$skill->requiredTargeting->value} weapon.",
            default => null,
        };
    }

    /** A ship may Wait once per round, not as the last ship to act, and not after activating a skill this turn. */
    public function canWait(BattleState $state): bool
    {
        return count($state->queue) > 1 && ! in_array($state->queue[0], $state->waited, true) && ! $state->skillThisTurn;
    }

    /** Sum of one modifier over the effects on a combatant. */
    public function modifier(BattleState $state, string $id, SkillModifier $modifier): int
    {
        return array_sum(array_map(fn (Effect $effect) => $effect->modifier($modifier), $state->effectsOn($id)));
    }

    /** @param  list<string>  $targets */
    private function attack(BattleState $state, Combatant $actor, array $targets): void
    {
        $this->assertTargets($state, $actor, $targets, $this->attackTargetsToSelect($state, $actor));

        $this->emit(CombatEventType::AttackStarted, ['attacker' => $actor->id, 'weapon' => $actor->weapon->designId, 'targets' => $targets]);
        $this->fire($state, $actor, $targets, 100, null);

        // Rapid Reload: a follow-up volley along the weapon's normal targeting, at reduced damage.
        foreach ($state->effectsOn($actor->id) as $effect) {
            $percent = $effect->modifier(SkillModifier::FollowUpVolley);
            if ($percent > 0 && $state->surviving($actor->side->opponent()) !== []) {
                $this->emit(CombatEventType::AttackStarted, [
                    'attacker' => $actor->id, 'weapon' => $actor->weapon->designId, 'targets' => $targets,
                    'skill' => $effect->skillId, 'damagePercent' => $percent,
                ]);
                $this->fire($state, $actor, $targets, $percent, $effect->skillId);
            }
        }

        // Attack buffs are consumed only by Attack.
        $this->expireEffects($state, fn (Effect $effect) => $effect->combatantId === $actor->id && $effect->untilAttack(), 'consumed');
        $this->endTurn($state, $actor);
    }

    /** @param  list<string>  $targets */
    private function fire(BattleState $state, Combatant $actor, array $targets, int $percent, ?string $skillId): void
    {
        $weapon = $actor->weapon;
        $count = $weapon->count ?? 1;
        $opponent = $actor->side->opponent();
        $focus = $weapon->targeting === WeaponTargeting::RandomTargets && $this->focused($state, $actor) ? $targets[0] : null;

        $picks = match ($weapon->targeting) {
            WeaponTargeting::SingleTarget => array_fill(0, $count, $targets[0]),
            WeaponTargeting::DistinctTargets => $targets,
            WeaponTargeting::RandomTargets => array_fill(0, $count, $focus),
            WeaponTargeting::AllEnemies => array_map(fn (Combatant $c) => $c->id, $state->surviving($opponent)),
        };

        foreach ($picks as $targetId) {
            if ($targetId === null) {
                $pool = $state->surviving($opponent);
                if ($pool === []) {
                    break;
                }
                $targetId = $pool[$this->randomizer->getInt(0, count($pool) - 1)]->id;
            }

            // Hits on a ship that has already sunk are lost; selected targets are not replaced.
            if ($state->afloat($targetId)) {
                $this->resolveHit($state, $actor, $state->combatant($targetId), $percent, $skillId);
            }
        }
    }

    private function resolveHit(BattleState $state, Combatant $attacker, Combatant $target, int $percent, ?string $skillId): void
    {
        $a = $attacker->stats;
        $t = $target->stats;
        $hit = ['attacker' => $attacker->id, 'target' => $target->id, 'skill' => $skillId];

        $accuracy = max(0, $a->accuracy + $this->modifier($state, $attacker->id, SkillModifier::Accuracy));
        $evasion = max(0, $t->evasion + $this->modifier($state, $target->id, SkillModifier::Evasion));
        $levelModifier = LevelGap::accuracyModifier($attacker->level, $target->level);
        $hitChance = self::clamp($accuracy * $attacker->weapon->accuracy / 100 - $evasion + $levelModifier, self::MIN_HIT_CHANCE, self::MAX_HIT_CHANCE) / 100;

        if ($this->randomizer->nextFloat() >= $hitChance) {
            $this->emit(CombatEventType::AttackMissed, $hit);

            return;
        }

        $critical = $this->randomizer->nextFloat() < self::clamp($a->criticalChance * (1 - $t->criticalResistance / 100), 0, 100) / 100;
        $damage = ($a->attack + $attacker->weapon->damage) * $percent / 100;
        if ($critical) {
            $damage *= $a->criticalDamage / 100;
        }
        $defense = $t->defense * (1 - self::clamp($this->modifier($state, $attacker->id, SkillModifier::ArmorIgnored), 0, 100) / 100);
        $damage *= 100 / (100 + $defense);
        $damage *= max(0, 1 + $this->modifier($state, $attacker->id, SkillModifier::DamageDealt) / 100);
        $damage *= max(0, 1 + $this->modifier($state, $target->id, SkillModifier::DamageTaken) / 100);
        if (in_array($target->id, $state->defending, true)) {
            $damage *= 1 - self::DEFEND_REDUCTION_PERCENT / 100;
        }
        $damage *= LevelGap::damageMultiplier($attacker->level, $target->level);
        $damage = max(1, (int) round($damage));

        $this->emit(CombatEventType::AttackHit, [...$hit, 'critical' => $critical]);
        if ($critical) {
            $this->emit(CombatEventType::CriticalHit, $hit);
        }

        $dealt = min($damage, $state->hull[$target->id]);
        $state->hull[$target->id] -= $dealt;
        $this->emit(CombatEventType::DamageApplied, ['target' => $target->id, 'amount' => $damage, 'hull' => $state->hull[$target->id]]);

        // Soul Harvest: heal by a share of the hull actually removed (overkill excluded), up to maximum hull.
        $lifeSteal = $this->modifier($state, $attacker->id, SkillModifier::LifeSteal);
        if ($lifeSteal > 0 && $state->afloat($attacker->id)) {
            $restored = min($a->hullPoints - $state->hull[$attacker->id], (int) round($dealt * $lifeSteal / 100));
            if ($restored > 0) {
                $state->hull[$attacker->id] += $restored;
                $this->emit(CombatEventType::HealingApplied, ['target' => $attacker->id, 'amount' => $restored, 'hull' => $state->hull[$attacker->id]]);
            }
        }

        if ($state->hull[$target->id] === 0) {
            $this->destroy($state, $target);
        }
    }

    private function destroy(BattleState $state, Combatant $target): void
    {
        $state->queue = array_values(array_diff($state->queue, [$target->id]));
        $state->effects = array_values(array_filter($state->effects, fn (Effect $effect) => $effect->combatantId !== $target->id));
        $this->emit(CombatEventType::ShipDestroyed, ['combatant' => $target->id]);
    }

    private function defend(BattleState $state, Combatant $actor): void
    {
        $state->defending[] = $actor->id;
        $this->emit(CombatEventType::ShipDefended, ['combatant' => $actor->id, 'reductionPercent' => self::DEFEND_REDUCTION_PERCENT]);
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
        $this->emit(CombatEventType::ShipWaited, ['combatant' => $actor->id]);
        $this->emit(CombatEventType::TurnStarted, ['combatant' => $state->queue[0], 'round' => $state->round]);
    }

    /**
     * The flagship activates at most one unused boss skill whose hull threshold it has reached: the highest threshold
     * first. It does not consume the turn. Remaining eligible skills wait for later turns.
     *
     * @return list<CombatEvent>
     */
    private function activateBossSkill(BattleState $state, Combatant $actor): array
    {
        $this->events = [];
        $eligible = array_filter(
            $state->bossSkills[$actor->id] ?? [],
            fn (BossSkill $skill) => ! in_array($skill->id, $state->usedSkills[$actor->side->value], true)
                && $actor->stats->hullPoints * $skill->hullThreshold >= $state->hull[$actor->id] * 100,
        );

        if ($eligible === [] || ! $state->afloat($actor->id)) {
            return [];
        }

        usort($eligible, fn (BossSkill $a, BossSkill $b) => $b->hullThreshold <=> $a->hullThreshold);
        $skill = $eligible[0];

        $state->usedSkills[$actor->side->value][] = $skill->id;
        $state->skillThisTurn = true;
        $this->emit(CombatEventType::SkillActivated, ['combatant' => $actor->id, 'skill' => $skill->id, 'targets' => [], 'name' => $skill->name]);
        $this->applySkillEffects($state, $skill->id, $skill->healPercent, $skill->modifiers, $skill->duration, match ($skill->target) {
            SkillTarget::Allies => $state->surviving($actor->side),
            default => [$actor],
        });

        return $this->flush();
    }

    private function activateEnemySkill(BattleState $state, Combatant $actor): array
    {
        if ($state->round < self::ENEMY_SKILL_ROUND || ! $state->afloat($actor->id)) {
            return [];
        }

        foreach ($state->loadouts[Side::Enemy->value] as $skillId) {
            $skill = $this->skills->find($skillId);
            if ($skill === null || $skill->target === SkillTarget::Enemy || $this->skillBlocker($state, $actor, $skill) !== null) {
                continue;
            }

            $this->events = [];
            $this->activateSkill($state, $actor, $skill->id, []);

            return $this->flush();
        }

        return [];
    }

    /**
     * @param  array<string, int>  $modifiers
     * @param  list<Combatant>  $recipients
     */
    private function applySkillEffects(BattleState $state, string $skillId, int $healPercent, array $modifiers, ?int $duration, array $recipients): void
    {
        if ($healPercent > 0) {
            foreach ($recipients as $recipient) {
                $max = $recipient->stats->hullPoints;
                $restored = min($max - $state->hull[$recipient->id], (int) round($max * $healPercent / 100));
                $state->hull[$recipient->id] += $restored;
                $this->emit(CombatEventType::HealingApplied, ['target' => $recipient->id, 'amount' => $restored, 'hull' => $state->hull[$recipient->id]]);
            }
        }

        if ($modifiers === []) {
            return;
        }

        foreach ($recipients as $recipient) {
            // Identical effects do not stack: reapplying refreshes the duration.
            $state->effects = array_values(array_filter(
                $state->effects,
                fn (Effect $effect) => ! ($effect->combatantId === $recipient->id && $effect->skillId === $skillId),
            ));
            $effect = new Effect($recipient->id, $skillId, $modifiers, $duration);
            $state->effects[] = $effect;
            $this->emit(CombatEventType::EffectApplied, ['target' => $recipient->id, 'skill' => $skillId, 'modifiers' => $modifiers, 'turns' => $effect->turnsLeft]);
        }
    }

    /** @param  list<string>  $targets */
    private function activateSkill(BattleState $state, Combatant $actor, string $skillId, array $targets): void
    {
        $skill = $this->skills->find($skillId) ?? throw new InvalidCombatAction("Unknown skill [{$skillId}].");
        $blocker = $this->skillBlocker($state, $actor, $skill);
        if ($blocker !== null) {
            throw new InvalidCombatAction($blocker);
        }
        $this->assertTargets($state, $actor, $targets, $skill->target === SkillTarget::Enemy ? 1 : 0);

        $state->usedSkills[$actor->side->value][] = $skill->id;
        $state->skillThisTurn = true;
        $this->emit(CombatEventType::SkillActivated, ['combatant' => $actor->id, 'skill' => $skill->id, 'targets' => $targets]);

        $recipients = match ($skill->target) {
            SkillTarget::Self => [$actor],
            SkillTarget::Enemy => [$state->combatant($targets[0])],
            SkillTarget::Allies => $state->surviving($actor->side),
            SkillTarget::Enemies => $state->surviving($actor->side->opponent()),
        };
        $untilAttack = isset($skill->modifiers[SkillModifier::FollowUpVolley->value]) || isset($skill->modifiers[SkillModifier::FocusedFire->value]);
        $this->applySkillEffects($state, $skill->id, $skill->healPercent, $skill->modifiers, $untilAttack ? null : $skill->duration, $recipients);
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
        $this->emit(CombatEventType::TurnEnded, ['combatant' => $actor->id]);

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
            $this->emit(CombatEventType::TurnStarted, ['combatant' => $state->queue[0], 'round' => $state->round]);
        }
    }

    /**
     * Initiative: surviving ships by speed (with speed effects), fastest first; ties go to the player fleet, then
     * formation order.
     */
    private function startRound(BattleState $state): void
    {
        $order = [...$state->surviving(Side::Player), ...$state->surviving(Side::Enemy)];
        $speed = fn (Combatant $c) => $c->stats->speed * max(0, 100 + $this->modifier($state, $c->id, SkillModifier::Speed));
        usort($order, fn (Combatant $a, Combatant $b) => $speed($b) <=> $speed($a));

        $state->queue = array_map(fn (Combatant $c) => $c->id, $order);
        $state->defendedLastRound = $state->round === 1 ? [] : $state->defending;
        $state->defending = [];
        $state->waited = [];
        $this->emit(CombatEventType::RoundStarted, ['round' => $state->round, 'queue' => $state->queue]);
        $this->emit(CombatEventType::TurnStarted, ['combatant' => $state->queue[0], 'round' => $state->round]);
    }

    private function finish(BattleState $state, BattleOutcome $outcome): void
    {
        $state->outcome = $outcome;
        $state->queue = [];
        $state->defending = [];
        $state->effects = [];
        $state->skillThisTurn = false;
        $this->emit(CombatEventType::BattleEnded, ['outcome' => $outcome->value, 'round' => $state->round, 'hull' => $state->hull]);
    }

    /** @param  callable(Effect): bool  $expires */
    private function expireEffects(BattleState $state, callable $expires, string $reason): void
    {
        $kept = [];
        foreach ($state->effects as $effect) {
            if ($expires($effect)) {
                $this->emit(CombatEventType::EffectExpired, ['target' => $effect->combatantId, 'skill' => $effect->skillId, 'reason' => $reason]);
            } else {
                $kept[] = $effect;
            }
        }
        $state->effects = $kept;
    }

    /** @param  list<string>  $targets */
    private function assertTargets(BattleState $state, Combatant $actor, array $targets, int $needed): void
    {
        $valid = array_map(fn (Combatant $c) => $c->id, $state->surviving($actor->side->opponent()));

        if (count($targets) !== $needed || count(array_unique($targets)) !== $needed || array_diff($targets, $valid) !== []) {
            throw new InvalidCombatAction("Select exactly {$needed} surviving enemy target(s).");
        }
    }

    /** Focused Assault sends every random hit of the next attack at one selected enemy. */
    private function focused(BattleState $state, Combatant $actor): bool
    {
        return $this->modifier($state, $actor->id, SkillModifier::FocusedFire) > 0;
    }

    /** @param  array<string, mixed>  $payload */
    private function emit(CombatEventType $type, array $payload): void
    {
        $this->events[] = new CombatEvent($type, $payload);
    }

    /** @return list<CombatEvent> */
    private function flush(): array
    {
        [$events, $this->events] = [$this->events, []];

        return $events;
    }

    private static function clamp(float|int $value, float|int $min, float|int $max): float|int
    {
        return min($max, max($min, $value));
    }
}
