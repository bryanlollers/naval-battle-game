<?php

namespace App\Data;

use App\Enums\SkillCategory;
use App\Enums\SkillModifier;
use App\Enums\SkillTarget;
use App\Enums\WeaponTargeting;
use InvalidArgumentException;

/** One player-owned battle skill, learned through research. Usable once per battle side; activation does not end the turn. */
final readonly class CaptainSkill
{
    /**
     * @param  string  $seaId  The major area whose opening makes the skill eligible for research.
     * @param  int  $researchCost  Gold paid when research starts.
     * @param  int  $researchHours  Research duration.
     * @param  array<string, int>  $modifiers  Temporary effect magnitudes keyed by SkillModifier value.
     * @param  int  $duration  Turns of the affected ship the temporary effects last; 0 for instant skills.
     *                         Attack buffs (follow-up volley, focused fire) instead last until the ship's next attack.
     * @param  int  $healPercent  Share of maximum hull HP restored instantly.
     * @param  list<int>  $attackPercents  Weapon attack sequences fired on activation, as a percent of normal damage.
     * @param  int|null  $maxHullPercent  Activation requires current hull HP at or below this share of maximum.
     * @param  WeaponTargeting|null  $requiredTargeting  Activation requires an equipped weapon with this targeting.
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public SkillCategory $category,
        public SkillTarget $target,
        public string $seaId,
        public int $researchCost,
        public int $researchHours,
        public array $modifiers = [],
        public int $duration = 0,
        public int $healPercent = 0,
        public array $attackPercents = [],
        public ?int $maxHullPercent = null,
        public ?WeaponTargeting $requiredTargeting = null,
    ) {
        if (preg_match('/^[a-z]+(-[a-z]+)*$/', $id) !== 1) {
            throw new InvalidArgumentException("Invalid skill id [{$id}].");
        }

        if ($researchCost <= 0 || $researchHours <= 0) {
            throw new InvalidArgumentException("Skill [{$id}] needs a positive research cost and duration.");
        }

        foreach ($modifiers as $modifier => $value) {
            if (SkillModifier::tryFrom($modifier) === null || $value === 0) {
                throw new InvalidArgumentException("Invalid modifier [{$modifier}] on skill [{$id}].");
            }
        }

        if (($modifiers === []) !== ($duration === 0) || $duration < 0) {
            throw new InvalidArgumentException("Skill [{$id}] needs a duration exactly when it has temporary effects.");
        }

        if ($modifiers === [] && $healPercent <= 0 && $attackPercents === []) {
            throw new InvalidArgumentException("Skill [{$id}] has no effect.");
        }
    }
}
