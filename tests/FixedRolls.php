<?php

namespace Tests;

use Random\Engine;

/** A random engine whose every roll is the same, for exact combat outcomes. */
final class FixedRolls implements Engine
{
    private function __construct(private string $byte) {}

    /** Every float roll is 0.0: every shot hits, and crits whenever the crit chance is above 0%. */
    public static function hits(): self
    {
        return new self("\x00");
    }

    /** Every float roll is ~0.996: every shot misses. All-0xff bytes would break Randomizer::getInt, so 0xfe. */
    public static function misses(): self
    {
        return new self("\xfe");
    }

    public function generate(): string
    {
        return str_repeat($this->byte, 8);
    }
}
