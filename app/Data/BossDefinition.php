<?php

namespace App\Data;

use App\Enums\BossRole;
use App\Enums\ShipFaction;
use InvalidArgumentException;

/** One major boss encounter: the fixed fleet that guards a sea, and the reward for its first defeat. */
final readonly class BossDefinition
{
    /** The most ships a boss fleet fields. */
    public const MAX_SHIPS = 3;

    /**
     * @param  list<BossCombatant>  $combatants  In formation order: escorts first, the flagship last.
     * @param  int  $hullPercent  Flagship hull, in percent of its upgraded value.
     * @param  int  $attackPercent  Flagship attack, in percent of its upgraded value.
     * @param  int  $defensePercent  Flagship defense, in percent of its upgraded value.
     * @param  list<BossSkill>  $skills  The flagship's skills.
     * @param  string  $background  Battle background id.
     * @param  ShipFaction  $faction  The colors the fleet flies; a player of the same faction meets a rival's ships instead.
     */
    public function __construct(
        public string $id,
        public string $missionId,
        public string $seaId,
        public string $name,
        public string $description,
        public int $requiredLevel,
        public array $combatants,
        public int $hullPercent,
        public int $attackPercent,
        public int $defensePercent,
        public array $skills,
        public int $xp,
        public int $gold,
        public string $background,
        public ShipFaction $faction,
    ) {
        if (! $faction->isSelectable()) {
            throw new InvalidArgumentException("Boss [{$id}] must sail under a selectable faction.");
        }

        $count = count($combatants);
        if ($count < 1 || $count > self::MAX_SHIPS) {
            throw new InvalidArgumentException("Boss [{$id}] needs 1 to ".self::MAX_SHIPS.' ships.');
        }

        $flagships = array_keys(array_filter($combatants, fn (BossCombatant $c) => $c->role === BossRole::Flagship));
        if ($flagships !== [$count - 1]) {
            throw new InvalidArgumentException("Boss [{$id}] needs exactly one flagship, placed last.");
        }

        if ($combatants[$count - 1]->name !== $name) {
            throw new InvalidArgumentException("Boss [{$id}] flagship must carry the boss name.");
        }

        foreach ([$hullPercent, $attackPercent, $defensePercent] as $percent) {
            if ($percent < 100) {
                throw new InvalidArgumentException("Boss [{$id}] multipliers must not weaken the flagship.");
            }
        }

        $skillIds = array_map(fn (BossSkill $skill) => $skill->id, $skills);
        if (count(array_unique($skillIds)) !== count($skillIds)) {
            throw new InvalidArgumentException("Boss [{$id}] has duplicate skills.");
        }

        if ($xp < 0 || $gold < 0) {
            throw new InvalidArgumentException("Boss [{$id}] rewards must not be negative.");
        }
    }

    public function flagship(): BossCombatant
    {
        return $this->combatants[count($this->combatants) - 1];
    }

    /** @return list<int> The level of every ship in the fleet. */
    public function levels(): array
    {
        return array_map(fn (BossCombatant $c) => $c->level, $this->combatants);
    }
}
