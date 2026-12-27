<?php

namespace App\Combat;

use App\Data\BossSkill;
use App\Enums\SkillModifier;
use InvalidArgumentException;

/**
 * The mutable state of one battle. CombatEngine is the only writer; persistence stores it through toArray/fromArray.
 */
final class BattleState
{
    /**
     * @param  array<string, Combatant>  $combatants  Keyed by combatant id, player fleet first, each side in formation order.
     * @param  array<string, int>  $hull  Current hull points by combatant id; 0 means destroyed.
     * @param  list<string>  $queue  Combatants still to act this round; the first is active.
     * @param  list<string>  $defending  Combatants that defended this round.
     * @param  list<string>  $defendedLastRound  Combatants that defended in the previous round.
     * @param  list<string>  $waited  Combatants that waited this round.
     * @param  list<Effect>  $effects
     * @param  array{player: list<string>, enemy: list<string>}  $loadouts  Skill ids each side may activate.
     * @param  array{player: list<string>, enemy: list<string>}  $usedSkills  Skill ids each side has used this battle.
     * @param  bool  $skillThisTurn  The active ship has activated a skill this turn.
     * @param  array<string, list<BossSkill>>  $bossSkills  Boss skills by the flagship's combatant id; used ones are in usedSkills.
     */
    public function __construct(
        public array $combatants,
        public array $hull,
        public array $queue = [],
        public array $defending = [],
        public array $defendedLastRound = [],
        public array $waited = [],
        public array $effects = [],
        public array $loadouts = ['player' => [], 'enemy' => []],
        public array $usedSkills = ['player' => [], 'enemy' => []],
        public bool $skillThisTurn = false,
        public int $round = 1,
        public ?BattleOutcome $outcome = null,
        public int $rulesVersion = CombatEngine::RULES_VERSION,
        public array $bossSkills = [],
    ) {}

    public function combatant(string $id): Combatant
    {
        return $this->combatants[$id] ?? throw new InvalidArgumentException("Unknown combatant [{$id}].");
    }

    public function active(): ?Combatant
    {
        return isset($this->queue[0]) ? $this->combatants[$this->queue[0]] : null;
    }

    public function isOver(): bool
    {
        return $this->outcome !== null;
    }

    public function afloat(string $id): bool
    {
        return ($this->hull[$id] ?? 0) > 0;
    }

    /** @return list<Combatant> Surviving combatants of one side, in formation order. */
    public function surviving(Side $side): array
    {
        return array_values(array_filter($this->combatants, fn (Combatant $c) => $c->side === $side && $this->afloat($c->id)));
    }

    /** @return list<Effect> */
    public function effectsOn(string $id): array
    {
        return array_values(array_filter($this->effects, fn (Effect $effect) => $effect->combatantId === $id));
    }

    public function modifier(string $id, SkillModifier $modifier): int
    {
        return array_sum(array_map(fn (Effect $effect) => $effect->modifier($modifier), $this->effectsOn($id)));
    }

    public function isFocused(string $id): bool
    {
        return $this->modifier($id, SkillModifier::FocusedFire) > 0;
    }

    public function assertTargets(Combatant $actor, array $targets, int $needed): void
    {
        $valid = array_map(fn (Combatant $c) => $c->id, $this->surviving($actor->side->opponent()));

        if (count($targets) !== $needed || count(array_unique($targets)) !== $needed || array_diff($targets, $valid) !== []) {
            throw new InvalidCombatAction("Select exactly {$needed} surviving enemy target(s).");
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'rulesVersion' => $this->rulesVersion,
            'round' => $this->round,
            'outcome' => $this->outcome?->value,
            'combatants' => array_values(array_map(fn (Combatant $c) => $c->toArray(), $this->combatants)),
            'hull' => $this->hull,
            'queue' => $this->queue,
            'defending' => $this->defending,
            'defendedLastRound' => $this->defendedLastRound,
            'waited' => $this->waited,
            'effects' => array_map(fn (Effect $effect) => $effect->toArray(), $this->effects),
            'loadouts' => $this->loadouts,
            'usedSkills' => $this->usedSkills,
            'skillThisTurn' => $this->skillThisTurn,
            'bossSkills' => array_map(fn (array $skills) => array_map(fn (BossSkill $skill) => $skill->toArray(), $skills), $this->bossSkills),
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $combatants = [];
        foreach ($data['combatants'] as $combatant) {
            $combatants[$combatant['id']] = Combatant::fromArray($combatant);
        }

        return new self(
            combatants: $combatants,
            hull: $data['hull'],
            queue: $data['queue'],
            defending: $data['defending'],
            defendedLastRound: $data['defendedLastRound'],
            waited: $data['waited'],
            effects: array_map(fn (array $effect) => Effect::fromArray($effect), $data['effects']),
            loadouts: $data['loadouts'],
            usedSkills: $data['usedSkills'],
            skillThisTurn: $data['skillThisTurn'],
            round: $data['round'],
            outcome: BattleOutcome::tryFrom($data['outcome'] ?? ''),
            rulesVersion: $data['rulesVersion'],
            bossSkills: array_map(fn (array $skills) => array_map(fn (array $skill) => BossSkill::fromArray($skill), $skills), $data['bossSkills']),
        );
    }
}
