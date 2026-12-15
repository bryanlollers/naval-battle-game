<?php

namespace App\Catalogs;

use InvalidArgumentException;

final readonly class PlayerProgressionCatalog
{
    public const MIN_LEVEL = 1;

    public const MAX_LEVEL = 50;

    public const LEVELS_PER_SUBAREA = 5;

    /** Provisional XP curve: BASE_XP + XP_PER_LEVEL × (level − 1). */
    public const BASE_XP = 300;

    public const XP_PER_LEVEL = 100;

    /** XP needed to advance from $level, or null at the maximum level. */
    public function xpToNextLevel(int $level): ?int
    {
        if ($level < self::MIN_LEVEL || $level > self::MAX_LEVEL) {
            throw new InvalidArgumentException('Player level must be between '.self::MIN_LEVEL.' and '.self::MAX_LEVEL.'.');
        }

        if ($level === self::MAX_LEVEL) {
            return null;
        }

        return self::BASE_XP + self::XP_PER_LEVEL * ($level - 1);
    }
}
