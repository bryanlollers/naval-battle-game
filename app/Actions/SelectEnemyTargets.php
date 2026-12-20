<?php

namespace App\Actions;

use App\Combat\Combatant;
use App\Data\TargetCandidate;
use App\Enums\WeaponTargeting;
use InvalidArgumentException;
use Random\Randomizer;

/**
 * Default enemy targeting: a weighted random choice that favours damaged and less evasive player ships.
 */
class SelectEnemyTargets
{
    /** Effective evasion cap, in percentage points. Proposed balancing value. */
    public const EVASION_CAP = Combatant::STAT_CAPS['evasion'];

    /** Extra weight for a ship at 0% hull compared with a ship at full hull. Proposed balancing value. */
    public const MISSING_HULL_WEIGHT = 1.0;

    /** Extra weight for a ship at 0% evasion compared with a ship at the evasion cap. Proposed balancing value. */
    public const LOW_EVASION_WEIGHT = 1.0;

    /** Integer resolution used to turn fractional weights into a weighted draw. */
    private const WEIGHT_SCALE = 10_000;

    public function __construct(private Randomizer $randomizer = new Randomizer) {}

    /**
     * @param  ?int  $count  The weapon's hit or target count; null for one hit per enemy.
     * @param  list<TargetCandidate>  $candidates  The surviving player ships.
     * @return list<string> The id of the target of each hit, in order.
     */
    public function execute(WeaponTargeting $targeting, ?int $count, array $candidates): array
    {
        if ($candidates === []) {
            throw new InvalidArgumentException('Enemy targeting needs at least one surviving target.');
        }

        $count ??= 1;

        return match ($targeting) {
            WeaponTargeting::SingleTarget => array_fill(0, $count, $this->weightedPick($candidates)->id),
            WeaponTargeting::DistinctTargets => $this->distinctPicks($candidates, $count),
            WeaponTargeting::RandomTargets => array_map(
                fn () => $candidates[$this->randomizer->getInt(0, count($candidates) - 1)]->id,
                range(1, $count),
            ),
            WeaponTargeting::AllEnemies => array_map(fn (TargetCandidate $candidate) => $candidate->id, $candidates),
        };
    }

    public static function weight(TargetCandidate $candidate): float
    {
        $missingHull = 1 - $candidate->currentHullPoints / $candidate->maxHullPoints;
        $lowEvasion = 1 - min($candidate->evasion, self::EVASION_CAP) / self::EVASION_CAP;

        return (1 + $missingHull * self::MISSING_HULL_WEIGHT) * (1 + $lowEvasion * self::LOW_EVASION_WEIGHT);
    }

    /**
     * @param  list<TargetCandidate>  $candidates
     * @return list<string>
     */
    private function distinctPicks(array $candidates, int $count): array
    {
        $ids = [];

        for ($i = min($count, count($candidates)); $i > 0; $i--) {
            $picked = $this->weightedPick($candidates);
            $ids[] = $picked->id;
            $candidates = array_values(array_filter($candidates, fn (TargetCandidate $candidate) => $candidate !== $picked));
        }

        return $ids;
    }

    /**
     * @param  list<TargetCandidate>  $candidates
     */
    private function weightedPick(array $candidates): TargetCandidate
    {
        $weights = array_map(fn (TargetCandidate $candidate) => (int) round(self::weight($candidate) * self::WEIGHT_SCALE), $candidates);
        $roll = $this->randomizer->getInt(1, array_sum($weights));

        foreach ($candidates as $index => $candidate) {
            $roll -= $weights[$index];

            if ($roll <= 0) {
                return $candidate;
            }
        }

        return $candidates[array_key_last($candidates)];
    }
}
