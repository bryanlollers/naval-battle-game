<?php

namespace Tests\Unit;

use App\Catalogs\PlayerProgressionCatalog;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlayerProgressionCatalogTest extends TestCase
{
    public function test_all_49_thresholds_follow_the_curve(): void
    {
        $catalog = new PlayerProgressionCatalog;

        $this->assertSame(300, $catalog->xpToNextLevel(1));
        $this->assertSame(1_200, $catalog->xpToNextLevel(10));
        $this->assertSame(5_100, $catalog->xpToNextLevel(49));

        for ($level = 1; $level <= 49; $level++) {
            $this->assertSame(300 + 100 * ($level - 1), $catalog->xpToNextLevel($level));
        }
    }

    public function test_max_level_has_no_threshold(): void
    {
        $this->assertSame(50, PlayerProgressionCatalog::MAX_LEVEL);
        $this->assertNull((new PlayerProgressionCatalog)->xpToNextLevel(50));
    }

    #[DataProvider('invalidLevels')]
    public function test_it_rejects_levels_outside_range(int $level): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PlayerProgressionCatalog)->xpToNextLevel($level);
    }

    public static function invalidLevels(): array
    {
        return [[0], [-1], [51]];
    }
}
