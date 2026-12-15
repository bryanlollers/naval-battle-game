<?php

namespace App\Data;

use InvalidArgumentException;

final readonly class SubareaDefinition
{
    public function __construct(
        public string $id,
        public string $name,
        public string $seaId,
        public int $tier,
        public int $minLevel,
        public int $maxLevel,
    ) {
        if ($tier < 1) {
            throw new InvalidArgumentException('Subarea tier must be at least 1.');
        }

        if ($minLevel < 1 || $maxLevel < $minLevel) {
            throw new InvalidArgumentException('Subarea level range is invalid.');
        }
    }

    public function containsLevel(int $level): bool
    {
        return $level >= $this->minLevel && $level <= $this->maxLevel;
    }
}
