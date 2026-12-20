<?php

namespace App\Combat;

final class LevelGap
{
    public const FREE_LEVELS = 3;

    public const ACCURACY_PER_LEVEL = 3;

    public const DAMAGE_PER_LEVEL = 5;

    public const MAX_ACCURACY_MODIFIER = 30;

    public const MAX_DAMAGE_MODIFIER = 50;

    public static function excess(int $attackerLevel, int $targetLevel): int
    {
        return max(0, abs($attackerLevel - $targetLevel) - self::FREE_LEVELS);
    }

    public static function accuracyModifier(int $attackerLevel, int $targetLevel): int
    {
        return ($attackerLevel <=> $targetLevel) * min(self::MAX_ACCURACY_MODIFIER, self::excess($attackerLevel, $targetLevel) * self::ACCURACY_PER_LEVEL);
    }

    public static function damageModifier(int $attackerLevel, int $targetLevel): int
    {
        return ($attackerLevel <=> $targetLevel) * min(self::MAX_DAMAGE_MODIFIER, self::excess($attackerLevel, $targetLevel) * self::DAMAGE_PER_LEVEL);
    }

    public static function damageMultiplier(int $attackerLevel, int $targetLevel): float
    {
        return 1.0 + self::damageModifier($attackerLevel, $targetLevel) / 100;
    }
}
