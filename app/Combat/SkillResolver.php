<?php

namespace App\Combat;

use App\Catalogs\CaptainSkillCatalog;
use App\Data\BossSkill;
use App\Data\CaptainSkill;
use App\Enums\SkillModifier;
use App\Enums\SkillTarget;

final readonly class SkillResolver
{
    public function __construct(
        private CaptainSkillCatalog $skills,
        private CombatEventLog $log,
    ) {}

    public function blocker(BattleState $state, Combatant $actor, CaptainSkill $skill): ?string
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

    public function activate(BattleState $state, Combatant $actor, string $skillId, array $targets): void
    {
        $skill = $this->skills->find($skillId) ?? throw new InvalidCombatAction("Unknown skill [{$skillId}].");
        $blocker = $this->blocker($state, $actor, $skill);
        if ($blocker !== null) {
            throw new InvalidCombatAction($blocker);
        }
        $state->assertTargets($actor, $targets, $skill->target === SkillTarget::Enemy ? 1 : 0);

        $this->apply($state, $actor, $skill, $targets);
    }

    public function activateBossSkill(BattleState $state, Combatant $actor): void
    {
        $eligible = array_filter(
            $state->bossSkills[$actor->id] ?? [],
            fn (BossSkill $skill) => ! in_array($skill->id, $state->usedSkills[$actor->side->value], true)
                && $actor->stats->hullPoints * $skill->hullThreshold >= $state->hull[$actor->id] * 100,
        );

        if ($eligible === [] || ! $state->afloat($actor->id)) {
            return;
        }

        usort($eligible, fn (BossSkill $a, BossSkill $b) => $b->hullThreshold <=> $a->hullThreshold);
        $skill = $eligible[0];

        $state->usedSkills[$actor->side->value][] = $skill->id;
        $state->skillThisTurn = true;
        $this->log->emit(CombatEventType::SkillActivated, ['combatant' => $actor->id, 'skill' => $skill->id, 'targets' => [], 'name' => $skill->name]);
        $this->applyEffects($state, $skill->id, $skill->healPercent, $skill->modifiers, $skill->duration, match ($skill->target) {
            SkillTarget::Allies => $state->surviving($actor->side),
            default => [$actor],
        });
    }

    public function activateEnemySkill(BattleState $state, Combatant $actor): void
    {
        if ($state->round < CombatEngine::ENEMY_SKILL_ROUND || ! $state->afloat($actor->id)) {
            return;
        }

        foreach ($state->loadouts[Side::Enemy->value] as $skillId) {
            $skill = $this->skills->find($skillId);
            if ($skill !== null && $skill->target !== SkillTarget::Enemy && $this->blocker($state, $actor, $skill) === null) {
                $this->apply($state, $actor, $skill, []);

                return;
            }
        }
    }

    private function apply(BattleState $state, Combatant $actor, CaptainSkill $skill, array $targets): void
    {
        $state->usedSkills[$actor->side->value][] = $skill->id;
        $state->skillThisTurn = true;
        $this->log->emit(CombatEventType::SkillActivated, ['combatant' => $actor->id, 'skill' => $skill->id, 'targets' => $targets]);

        $recipients = match ($skill->target) {
            SkillTarget::Self => [$actor],
            SkillTarget::Enemy => [$state->combatant($targets[0])],
            SkillTarget::Allies => $state->surviving($actor->side),
            SkillTarget::Enemies => $state->surviving($actor->side->opponent()),
        };
        $untilAttack = isset($skill->modifiers[SkillModifier::FollowUpVolley->value]) || isset($skill->modifiers[SkillModifier::FocusedFire->value]);
        $this->applyEffects($state, $skill->id, $skill->healPercent, $skill->modifiers, $untilAttack ? null : $skill->duration, $recipients);
    }

    private function applyEffects(BattleState $state, string $skillId, int $healPercent, array $modifiers, ?int $duration, array $recipients): void
    {
        if ($healPercent > 0) {
            foreach ($recipients as $recipient) {
                $max = $recipient->stats->hullPoints;
                $restored = min($max - $state->hull[$recipient->id], (int) round($max * $healPercent / 100));
                $state->hull[$recipient->id] += $restored;
                $this->log->emit(CombatEventType::HealingApplied, ['target' => $recipient->id, 'amount' => $restored, 'hull' => $state->hull[$recipient->id]]);
            }
        }

        if ($modifiers === []) {
            return;
        }

        foreach ($recipients as $recipient) {
            $state->effects = array_values(array_filter(
                $state->effects,
                fn (Effect $effect) => ! ($effect->combatantId === $recipient->id && $effect->skillId === $skillId),
            ));
            $effect = new Effect($recipient->id, $skillId, $modifiers, $duration);
            $state->effects[] = $effect;
            $this->log->emit(CombatEventType::EffectApplied, ['target' => $recipient->id, 'skill' => $skillId, 'modifiers' => $modifiers, 'turns' => $effect->turnsLeft]);
        }
    }
}
