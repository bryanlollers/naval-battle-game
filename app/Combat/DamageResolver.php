<?php

namespace App\Combat;

use App\Enums\SkillModifier;
use App\Enums\WeaponTargeting;
use Random\Randomizer;

final readonly class DamageResolver
{
    public function __construct(
        private Randomizer $randomizer,
        private CombatEventLog $log,
    ) {}

    public function fire(BattleState $state, Combatant $actor, array $targets, int $percent, ?string $skillId): void
    {
        $weapon = $actor->weapon;
        $count = $weapon->count ?? 1;
        $opponent = $actor->side->opponent();
        $focus = $weapon->targeting === WeaponTargeting::RandomTargets && $state->isFocused($actor->id) ? $targets[0] : null;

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

        $accuracy = max(0, $a->accuracy + $state->modifier($attacker->id, SkillModifier::Accuracy));
        $evasion = max(0, $t->evasion + $state->modifier($target->id, SkillModifier::Evasion));
        $levelModifier = LevelGap::accuracyModifier($attacker->level, $target->level);
        $hitChance = self::clamp($accuracy * $attacker->weapon->accuracy / 100 - $evasion + $levelModifier, CombatEngine::MIN_HIT_CHANCE, CombatEngine::MAX_HIT_CHANCE) / 100;

        if ($this->randomizer->nextFloat() >= $hitChance) {
            $this->log->emit(CombatEventType::AttackMissed, $hit);

            return;
        }

        $critical = $this->randomizer->nextFloat() < self::clamp($a->criticalChance * (1 - $t->criticalResistance / 100), 0, 100) / 100;
        $damage = ($a->attack + $attacker->weapon->damage) * $percent / 100;
        if ($critical) {
            $damage *= $a->criticalDamage / 100;
        }
        $defense = $t->defense * (1 - self::clamp($state->modifier($attacker->id, SkillModifier::ArmorIgnored), 0, 100) / 100);
        $damage *= 100 / (100 + $defense);
        $damage *= max(0, 1 + $state->modifier($attacker->id, SkillModifier::DamageDealt) / 100);
        $damage *= max(0, 1 + $state->modifier($target->id, SkillModifier::DamageTaken) / 100);
        if (in_array($target->id, $state->defending, true)) {
            $damage *= 1 - CombatEngine::DEFEND_REDUCTION_PERCENT / 100;
        }
        $damage *= LevelGap::damageMultiplier($attacker->level, $target->level);
        $damage = max(1, (int) round($damage));

        $this->log->emit(CombatEventType::AttackHit, [...$hit, 'critical' => $critical]);
        if ($critical) {
            $this->log->emit(CombatEventType::CriticalHit, $hit);
        }

        $dealt = min($damage, $state->hull[$target->id]);
        $state->hull[$target->id] -= $dealt;
        $this->log->emit(CombatEventType::DamageApplied, ['target' => $target->id, 'amount' => $damage, 'hull' => $state->hull[$target->id]]);

        $this->stealLife($state, $attacker, $dealt);

        if ($state->hull[$target->id] === 0) {
            $this->destroy($state, $target);
        }
    }

    private function stealLife(BattleState $state, Combatant $attacker, int $dealt): void
    {
        $lifeSteal = $state->modifier($attacker->id, SkillModifier::LifeSteal);
        if ($lifeSteal <= 0 || ! $state->afloat($attacker->id)) {
            return;
        }

        $restored = min($attacker->stats->hullPoints - $state->hull[$attacker->id], (int) round($dealt * $lifeSteal / 100));
        if ($restored > 0) {
            $state->hull[$attacker->id] += $restored;
            $this->log->emit(CombatEventType::HealingApplied, ['target' => $attacker->id, 'amount' => $restored, 'hull' => $state->hull[$attacker->id]]);
        }
    }

    private function destroy(BattleState $state, Combatant $target): void
    {
        $state->queue = array_values(array_diff($state->queue, [$target->id]));
        $state->effects = array_values(array_filter($state->effects, fn (Effect $effect) => $effect->combatantId !== $target->id));
        $this->log->emit(CombatEventType::ShipDestroyed, ['combatant' => $target->id]);
    }

    private static function clamp(float|int $value, float|int $min, float|int $max): float|int
    {
        return min($max, max($min, $value));
    }
}
