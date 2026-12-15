<?php

namespace App\Combat;

use InvalidArgumentException;

/** One action submitted for the active ship (or a player surrender). */
final readonly class CombatAction
{
    /**
     * @param  list<string>  $targets  Selected enemy combatant ids, when the weapon or skill needs them.
     */
    public function __construct(
        public ActionType $type,
        public array $targets = [],
        public ?string $skillId = null,
    ) {
        if (($type === ActionType::Skill) !== ($skillId !== null)) {
            throw new InvalidArgumentException('A skill id is required exactly for skill actions.');
        }
    }

    /** @param  list<string>  $targets */
    public static function attack(array $targets = []): self
    {
        return new self(ActionType::Attack, $targets);
    }

    public static function defend(): self
    {
        return new self(ActionType::Defend);
    }

    public static function wait(): self
    {
        return new self(ActionType::Wait);
    }

    /** @param  list<string>  $targets */
    public static function skill(string $skillId, array $targets = []): self
    {
        return new self(ActionType::Skill, $targets, $skillId);
    }

    public static function surrender(): self
    {
        return new self(ActionType::Surrender);
    }
}
