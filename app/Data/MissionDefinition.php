<?php

namespace App\Data;

use App\Enums\MissionType;
use App\Enums\SalvageShipSize;
use App\Enums\ShipFaction;
use App\Enums\ShipType;
use InvalidArgumentException;
use Random\Randomizer;

final readonly class MissionDefinition
{
    /** Salvage dispatch durations in days. */
    public const SALVAGE_DAYS = [2, 4, 6, 8];

    public const SALVAGE_GOLD_PER_TIER_DAY = 3_000;

    public const BATTLE_XP_PER_TIER = 100;

    /** Victory XP and gold bonus, in percent of the base, for each enemy ship beyond the first. */
    public const BONUS_PERCENT_PER_EXTRA_ENEMY = 15;

    /** Victory XP and gold bonus, in percent of the base, for each level an enemy ship rolled above the subarea's minimum. */
    public const BONUS_PERCENT_PER_ENEMY_LEVEL = 2;

    public const BATTLE_GOLD_PER_TIER = 500;

    public const BATTLE_MIN_ENEMIES = 1;

    public const BATTLE_MAX_ENEMIES = 3;

    /**
     * @param  string  $summary  One line shown on the mission list.
     * @param  ?string  $subareaId  Null for a sea's boss mission.
     * @param  int  $tier  Subarea tier for salvage and battle; the sea's last subarea tier for a boss.
     * @param  array<string, int>  $enemyShipWeights  Battle only: percent chance of each enemy ship type, keyed by ShipType value.
     *                                                Empty for salvage and for bosses, whose encounter is fixed.
     * @param  array<int, int>  $enemyFleetSizeWeights  Battle only: percent chance of each enemy fleet size, keyed by ship count.
     */
    public function __construct(
        public string $id,
        public string $summary,
        public MissionType $type,
        public string $seaId,
        public ?string $subareaId,
        public int $tier,
        public int $minEnemyLevel,
        public int $maxEnemyLevel,
        public array $enemyShipWeights = [],
        public array $enemyFleetSizeWeights = [],
    ) {
        if (($type === MissionType::Boss) !== ($subareaId === null)) {
            throw new InvalidArgumentException('Only boss missions have no subarea.');
        }

        if ($type !== MissionType::Battle) {
            if ($enemyShipWeights !== [] || $enemyFleetSizeWeights !== []) {
                throw new InvalidArgumentException('Only battle missions roll random enemy ship types.');
            }

            return;
        }

        foreach ($enemyShipWeights as $shipType => $weight) {
            if (ShipType::tryFrom($shipType) === null || $weight < 0) {
                throw new InvalidArgumentException("Invalid enemy ship weight for {$shipType}.");
            }
        }

        if (array_sum($enemyShipWeights) !== 100) {
            throw new InvalidArgumentException('Enemy ship weights must total 100.');
        }

        foreach ($enemyFleetSizeWeights as $size => $weight) {
            if ($size < self::BATTLE_MIN_ENEMIES || $size > self::BATTLE_MAX_ENEMIES || $weight < 0) {
                throw new InvalidArgumentException("Invalid enemy fleet size weight for {$size} ships.");
            }
        }

        if (array_sum($enemyFleetSizeWeights) !== 100) {
            throw new InvalidArgumentException('Enemy fleet size weights must total 100.');
        }
    }

    /** Rolls how many enemy ships a battle has. */
    public function rollEnemyFleetSize(Randomizer $random): int
    {
        return $this->pickWeighted($this->enemyFleetSizeWeights, $random);
    }

    /** Rolls the type of one enemy ship in a battle. */
    public function rollEnemyShipType(Randomizer $random): ShipType
    {
        return ShipType::from($this->pickWeighted($this->enemyShipWeights, $random));
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, int>  $weights  Percent weights totalling 100.
     * @return TKey
     */
    private function pickWeighted(array $weights, Randomizer $random): int|string
    {
        if ($this->type !== MissionType::Battle) {
            throw new InvalidArgumentException('Only battle missions roll random enemies.');
        }

        $roll = $random->getInt(1, 100);

        foreach ($weights as $key => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                return $key;
            }
        }

        throw new \LogicException('Weights do not cover the roll.');
    }

    /** Rolls one enemy ship's level within the subarea's level range. */
    public function rollEnemyLevel(Randomizer $random): int
    {
        if ($this->type !== MissionType::Battle) {
            throw new InvalidArgumentException('Only battle missions roll random enemy levels.');
        }

        return $random->getInt($this->minEnemyLevel, $this->maxEnemyLevel);
    }

    /** Rolls one enemy ship's design id: a ship of the given enemy faction, of a rolled type. */
    public function rollEnemyShipDesignId(ShipFaction $enemyFaction, Randomizer $random): string
    {
        return $enemyFaction->value.'-'.$this->rollEnemyShipType($random)->value;
    }

    public function isRepeatable(): bool
    {
        return $this->type !== MissionType::Boss;
    }

    public function salvageGold(int $days, SalvageShipSize $size): int
    {
        if ($this->type !== MissionType::Salvage) {
            throw new InvalidArgumentException('Only salvage missions pay per day.');
        }

        if (! in_array($days, self::SALVAGE_DAYS, true)) {
            throw new InvalidArgumentException('Salvage duration must be one of '.implode(', ', self::SALVAGE_DAYS).' days.');
        }

        return intdiv(self::SALVAGE_GOLD_PER_TIER_DAY * $this->tier * $days * $size->goldMultiplierPercent(), 100);
    }

    /**
     * XP for a battle victory: the tier's base, raised by the enemy bonus. Salvage and bosses pay none here; a boss's
     * fixed reward is in BossCatalog.
     *
     * @param  list<int>  $enemyLevels  The level of every enemy ship in the battle.
     */
    public function victoryXp(array $enemyLevels): int
    {
        return $this->withEnemyBonus(self::BATTLE_XP_PER_TIER, $enemyLevels);
    }

    /**
     * Gold for a battle victory: the tier's base, raised by the enemy bonus. Salvage and bosses pay none here; a boss's
     * fixed reward is in BossCatalog.
     *
     * @param  list<int>  $enemyLevels  The level of every enemy ship in the battle.
     */
    public function victoryGold(array $enemyLevels): int
    {
        return $this->withEnemyBonus(self::BATTLE_GOLD_PER_TIER, $enemyLevels);
    }

    /**
     * A battle reward: per tier, plus a bonus for each enemy ship beyond the first and for each level every enemy ship
     * rolled above the subarea's minimum.
     *
     * @param  list<int>  $enemyLevels
     */
    private function withEnemyBonus(int $perTier, array $enemyLevels): int
    {
        if ($this->type !== MissionType::Battle) {
            return 0;
        }

        $levelsAboveMinimum = array_sum(array_map(fn (int $level) => max(0, $level - $this->minEnemyLevel), $enemyLevels));
        $bonusPercent = self::BONUS_PERCENT_PER_EXTRA_ENEMY * max(0, count($enemyLevels) - 1)
            + self::BONUS_PERCENT_PER_ENEMY_LEVEL * $levelsAboveMinimum;

        return intdiv($perTier * $this->tier * (100 + $bonusPercent), 100);
    }
}
