<?php

namespace Tests\Unit;

use App\Catalogs\PlayerProgressionCatalog;
use App\Models\Player;
use PHPUnit\Framework\TestCase;

class PlayerExperienceTest extends TestCase
{
    private function player(int $level, int $experience): Player
    {
        $player = new Player;
        $player->level = $level;
        $player->experience = $experience;

        return $player;
    }

    public function test_experience_accrues_below_the_next_level(): void
    {
        $player = $this->player(1, 100);

        $this->assertSame(0, $player->gainExperience(100, new PlayerProgressionCatalog));
        $this->assertSame([1, 200], [$player->level, $player->experience]);
    }

    public function test_experience_can_cover_several_levels(): void
    {
        $player = $this->player(1, 0);

        // Level 1 needs 300, level 2 needs 400.
        $this->assertSame(2, $player->gainExperience(750, new PlayerProgressionCatalog));
        $this->assertSame([3, 50], [$player->level, $player->experience]);
    }

    public function test_experience_stops_at_the_maximum_level(): void
    {
        $player = $this->player(PlayerProgressionCatalog::MAX_LEVEL - 1, 0);

        $this->assertSame(1, $player->gainExperience(1_000_000, new PlayerProgressionCatalog));
        $this->assertSame([PlayerProgressionCatalog::MAX_LEVEL, 0], [$player->level, $player->experience]);
    }
}
