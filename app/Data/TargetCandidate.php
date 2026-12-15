<?php

namespace App\Data;

use InvalidArgumentException;

/**
 * A surviving ship that an attack may target. Evasion is the effective value in whole percentage points.
 */
final readonly class TargetCandidate
{
    public function __construct(
        public string $id,
        public int $currentHullPoints,
        public int $maxHullPoints,
        public int $evasion,
    ) {
        if ($maxHullPoints < 1) {
            throw new InvalidArgumentException('Maximum hull points must be at least 1.');
        }

        if ($currentHullPoints < 1 || $currentHullPoints > $maxHullPoints) {
            throw new InvalidArgumentException('A target candidate must be afloat, with current hull points between 1 and its maximum.');
        }

        if ($evasion < 0) {
            throw new InvalidArgumentException('Evasion cannot be negative.');
        }
    }
}
