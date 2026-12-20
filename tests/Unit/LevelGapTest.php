<?php

namespace Tests\Unit;

use App\Combat\LevelGap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LevelGapTest extends TestCase
{
    /** @return array<string, array{int, int, int}> */
    public static function gaps(): array
    {
        return [
            'equal' => [0, 0, 0],
            '1 below' => [1, 0, 0],
            '3 below' => [3, 0, 0],
            '4 below' => [4, 3, 5],
            '5 below' => [5, 6, 10],
            '8 below' => [8, 15, 25],
            '12 below' => [12, 27, 45],
            '13 below' => [13, 30, 50],
            '30 below' => [30, 30, 50],
        ];
    }

    #[DataProvider('gaps')]
    public function test_modifiers_scale_past_the_free_levels_up_to_their_caps(int $gap, int $accuracy, int $damage): void
    {
        $this->assertSame(-$accuracy, LevelGap::accuracyModifier(10, 10 + $gap));
        $this->assertSame(-$damage, LevelGap::damageModifier(10, 10 + $gap));
        $this->assertEqualsWithDelta(1 - $damage / 100, LevelGap::damageMultiplier(10, 10 + $gap), 1e-9);

        $this->assertSame($accuracy, LevelGap::accuracyModifier(10 + $gap, 10));
        $this->assertSame($damage, LevelGap::damageModifier(10 + $gap, 10));
        $this->assertEqualsWithDelta(1 + $damage / 100, LevelGap::damageMultiplier(10 + $gap, 10), 1e-9);
    }
}
