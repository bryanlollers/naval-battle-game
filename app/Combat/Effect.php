<?php

namespace App\Combat;

use App\Enums\SkillModifier;

/** A temporary skill effect on one combatant. */
final readonly class Effect
{
    /**
     * @param  array<string, int>  $modifiers  Magnitudes keyed by SkillModifier value.
     * @param  ?int  $turnsLeft  Affected-ship turns remaining; null for attack buffs, which last until the ship's next Attack.
     */
    public function __construct(
        public string $combatantId,
        public string $skillId,
        public array $modifiers,
        public ?int $turnsLeft,
    ) {}

    public function untilAttack(): bool
    {
        return $this->turnsLeft === null;
    }

    public function modifier(SkillModifier $modifier): int
    {
        return $this->modifiers[$modifier->value] ?? 0;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['combatantId' => $this->combatantId, 'skillId' => $this->skillId, 'modifiers' => $this->modifiers, 'turnsLeft' => $this->turnsLeft];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self($data['combatantId'], $data['skillId'], $data['modifiers'], $data['turnsLeft']);
    }
}
