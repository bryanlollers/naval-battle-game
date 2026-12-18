<?php

namespace App\Data;

use App\Enums\SkillModifier;
use App\Enums\SkillTarget;
use InvalidArgumentException;

/**
 * A boss-exclusive skill. The flagship activates it on its own at the start of its turn, once its hull falls to the
 * threshold; never through research or loadouts.
 */
final readonly class BossSkill
{
    /** Duration of an effect that lasts only for the flagship's current turn. */
    public const CURRENT_TURN = 1;

    /**
     * @param  int  $hullThreshold  Activates at or below this share of maximum hull, in percent.
     * @param  SkillTarget  $target  Self, or Allies: every surviving ship of the boss fleet.
     * @param  array<string, int>  $modifiers  Effect magnitudes keyed by SkillModifier value.
     * @param  int  $duration  Turns of each affected ship the effects last; 0 for instant skills.
     * @param  int  $healPercent  Share of the flagship's maximum hull restored instantly.
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public int $hullThreshold,
        public SkillTarget $target,
        public array $modifiers = [],
        public int $duration = 0,
        public int $healPercent = 0,
    ) {
        if (preg_match('/^[a-z]+(-[a-z]+)*$/', $id) !== 1) {
            throw new InvalidArgumentException("Invalid boss skill id [{$id}].");
        }

        if ($hullThreshold < 1 || $hullThreshold > 100) {
            throw new InvalidArgumentException("Boss skill [{$id}] needs a hull threshold between 1 and 100.");
        }

        if ($target === SkillTarget::Enemy || $target === SkillTarget::Enemies) {
            throw new InvalidArgumentException("Boss skill [{$id}] targets itself or its allies.");
        }

        foreach ($modifiers as $modifier => $value) {
            if (SkillModifier::tryFrom($modifier) === null || $value === 0) {
                throw new InvalidArgumentException("Invalid modifier [{$modifier}] on boss skill [{$id}].");
            }
        }

        if (($modifiers === []) !== ($duration === 0) || $duration < 0) {
            throw new InvalidArgumentException("Boss skill [{$id}] needs a duration exactly when it has effects.");
        }

        if ($modifiers === [] && $healPercent <= 0) {
            throw new InvalidArgumentException("Boss skill [{$id}] has no effect.");
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'hullThreshold' => $this->hullThreshold,
            'target' => $this->target->value,
            'modifiers' => $this->modifiers,
            'duration' => $this->duration,
            'healPercent' => $this->healPercent,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            name: $data['name'],
            description: $data['description'],
            hullThreshold: $data['hullThreshold'],
            target: SkillTarget::from($data['target']),
            modifiers: $data['modifiers'],
            duration: $data['duration'],
            healPercent: $data['healPercent'],
        );
    }
}
