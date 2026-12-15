<?php

namespace App\Combat;

/**
 * Penalties on an attacker that is lower-level than its target. A higher-level attacker gains nothing. Both sides follow
 * the same rules, and levels come from the battle snapshot.
 */
final class LevelGap
{
    /** Levels an attacker may trail its target by before any penalty. */
    public const FREE_LEVELS = 3;

    /** Hit chance lost per level beyond the free levels, in percentage points. */
    public const ACCURACY_PER_LEVEL = 3;

    /** Damage lost per level beyond the free levels, in percent. */
    public const DAMAGE_PER_LEVEL = 5;

    public const MAX_ACCURACY_PENALTY = 30;

    public const MAX_DAMAGE_PENALTY = 50;

    /** Levels the attacker trails its target by beyond the free levels. */
    public static function excess(int $attackerLevel, int $targetLevel): int
    {
        return max(0, $targetLevel - $attackerLevel - self::FREE_LEVELS);
    }

    /** Percentage points subtracted from the hit chance. */
    public static function accuracyPenalty(int $attackerLevel, int $targetLevel): int
    {
        return min(self::MAX_ACCURACY_PENALTY, self::excess($attackerLevel, $targetLevel) * self::ACCURACY_PER_LEVEL);
    }

    /** Percent of damage removed. */
    public static function damagePenalty(int $attackerLevel, int $targetLevel): int
    {
        return min(self::MAX_DAMAGE_PENALTY, self::excess($attackerLevel, $targetLevel) * self::DAMAGE_PER_LEVEL);
    }

    public static function damageMultiplier(int $attackerLevel, int $targetLevel): float
    {
        return 1 - self::damagePenalty($attackerLevel, $targetLevel) / 100;
    }
}
