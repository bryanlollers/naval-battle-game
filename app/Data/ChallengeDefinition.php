<?php

namespace App\Data;

use App\Enums\BossRole;
use App\Enums\ShipFaction;
use InvalidArgumentException;

/** One Faction Challenge: a captain of CharacterCatalog, their preset fleet, and the reward for beating it. */
final readonly class ChallengeDefinition
{
    private const MASTERY_PER_TIER = 2;

    /** Replays pay this percent of the first-win reward. */
    public const REPLAY_REWARD_PERCENT = 25;

    /** Prefix of a challenge's mission id: challenge-{captainId}. */
    public const MISSION_PREFIX = 'challenge-';

    /**
     * @param  int  $position  Place in the faction's roster, from 0.
     * @param  int  $tier  position + 1.
     * @param  list<ChallengeShip>  $ships  In formation order: escorts first, the flagship last.
     * @param  int  $hullPercent  Flagship hull, in percent of its upgraded value.
     * @param  int  $attackPercent  Flagship attack, in percent of its upgraded value.
     * @param  int  $defensePercent  Flagship defense, in percent of its upgraded value.
     * @param  int  $gold  First-win gold.
     */
    public function __construct(
        public string $captainId,
        public ShipFaction $faction,
        public string $name,
        public int $position,
        public bool $boss,
        public int $tier,
        public array $ships,
        public int $hullPercent,
        public int $attackPercent,
        public int $defensePercent,
        public int $gold,
    ) {
        $count = count($ships);
        if ($count < 1 || $count > BossDefinition::MAX_SHIPS) {
            throw new InvalidArgumentException("Challenge [{$captainId}] needs 1 to ".BossDefinition::MAX_SHIPS.' ships.');
        }

        $flagships = array_keys(array_filter($ships, fn (ChallengeShip $ship) => $ship->role === BossRole::Flagship));
        if ($flagships !== [$count - 1]) {
            throw new InvalidArgumentException("Challenge [{$captainId}] needs exactly one flagship, placed last.");
        }

        if ($ships[$count - 1]->name !== $name) {
            throw new InvalidArgumentException("Challenge [{$captainId}] flagship must carry the captain's name.");
        }

        foreach ([$hullPercent, $attackPercent, $defensePercent] as $percent) {
            if ($percent < 100) {
                throw new InvalidArgumentException("Challenge [{$captainId}] multipliers must not weaken the flagship.");
            }
        }

        if ($gold < 0) {
            throw new InvalidArgumentException("Challenge [{$captainId}] rewards must not be negative.");
        }
    }

    public function mastery(): MasteryAllocations
    {
        return new MasteryAllocations(array_fill_keys(array_keys(MasteryAllocations::BONUS_PER_POINT), $this->tier * self::MASTERY_PER_TIER));
    }

    public function missionId(): string
    {
        return self::MISSION_PREFIX.$this->captainId;
    }

    /** The captain beaten to unlock this one: the previous in the roster, or null for the first. */
    public function previousCaptainId(): ?string
    {
        return $this->position === 0 ? null : "{$this->faction->value}-{$this->position}";
    }

    public function flagship(): ChallengeShip
    {
        return $this->ships[count($this->ships) - 1];
    }

    /** The flagship's level: the challenge's headline level. */
    public function level(): int
    {
        return $this->flagship()->loadout->level;
    }

    /** @return list<int> The level of every ship in the fleet. */
    public function levels(): array
    {
        return array_map(fn (ChallengeShip $ship) => $ship->loadout->level, $this->ships);
    }

    public function replayGold(): int
    {
        return intdiv($this->gold * self::REPLAY_REWARD_PERCENT, 100);
    }
}
