<?php

namespace App\Data;

use App\Enums\ShipFaction;
use App\Enums\SkillCategory;
use App\Enums\SkillModifier;
use App\Enums\SkillTarget;
use App\Enums\WeaponTargeting;
use InvalidArgumentException;

/**
 * One player-owned battle skill, learned through research. Usable once per battle side; activation does not end the turn.
 * A faction-exclusive skill is granted free at onboarding to players of its faction and is never researched.
 * Dreadtide Legion has one too, though it is not selectable yet.
 */
final readonly class CaptainSkill
{
    /**
     * @param  string|null  $seaId  The major area whose opening makes the skill eligible for research; null for faction skills.
     * @param  int  $researchCost  Gold paid when research starts.
     * @param  int  $researchHours  Research duration.
     * @param  array<string, int>  $modifiers  Temporary effect magnitudes keyed by SkillModifier value.
     * @param  int  $duration  Turns of the affected ship the temporary effects last; 0 for instant skills.
     *                         Attack buffs (follow-up volley, focused fire) instead last until the ship's next attack.
     * @param  int  $healPercent  Share of maximum hull HP restored instantly.
     * @param  int|null  $maxHullPercent  Activation requires current hull HP at or below this share of maximum.
     * @param  WeaponTargeting|null  $requiredTargeting  Activation requires an equipped weapon with this targeting.
     * @param  ShipFaction|null  $faction  The faction this skill is exclusive to; null for universal skills.
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public SkillCategory $category,
        public SkillTarget $target,
        public ?string $seaId,
        public int $researchCost,
        public int $researchHours,
        public array $modifiers = [],
        public int $duration = 0,
        public int $healPercent = 0,
        public ?int $maxHullPercent = null,
        public ?WeaponTargeting $requiredTargeting = null,
        public ?ShipFaction $faction = null,
    ) {
        if (preg_match('/^[a-z]+(-[a-z]+)*$/', $id) !== 1) {
            throw new InvalidArgumentException("Invalid skill id [{$id}].");
        }

        if ($faction !== null) {
            if ($seaId !== null || $researchCost !== 0 || $researchHours !== 0) {
                throw new InvalidArgumentException("Faction skill [{$id}] needs no sea and no research cost or duration.");
            }
        } elseif ($seaId === null || $researchCost <= 0 || $researchHours <= 0) {
            throw new InvalidArgumentException("Skill [{$id}] needs a sea and a positive research cost and duration.");
        }

        foreach ($modifiers as $modifier => $value) {
            if (SkillModifier::tryFrom($modifier) === null || $value === 0) {
                throw new InvalidArgumentException("Invalid modifier [{$modifier}] on skill [{$id}].");
            }
        }

        if (($modifiers === []) !== ($duration === 0) || $duration < 0) {
            throw new InvalidArgumentException("Skill [{$id}] needs a duration exactly when it has temporary effects.");
        }

        if ($modifiers === [] && $healPercent <= 0) {
            throw new InvalidArgumentException("Skill [{$id}] has no effect.");
        }
    }

    public function isExclusive(): bool
    {
        return $this->faction !== null;
    }
}
