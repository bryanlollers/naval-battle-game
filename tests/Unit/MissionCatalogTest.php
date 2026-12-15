<?php

namespace Tests\Unit;

use App\Catalogs\MissionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WorldCatalog;
use App\Enums\MissionType;
use App\Enums\ShipFaction;
use App\Enums\ShipType;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class MissionCatalogTest extends TestCase
{
    public function test_each_subarea_has_salvage_and_battle_missions(): void
    {
        $catalog = new MissionCatalog;

        foreach ((new WorldCatalog)->subareas() as $subarea) {
            foreach ([MissionType::Salvage, MissionType::Battle] as $type) {
                $mission = $catalog->find("{$subarea->id}-{$type->value}");
                $this->assertNotNull($mission);
                $this->assertSame($type, $mission->type);
                $this->assertSame($subarea->seaId, $mission->seaId);
                $this->assertSame($subarea->tier, $mission->tier);
                $this->assertSame([$subarea->minLevel, $subarea->maxLevel], [$mission->minEnemyLevel, $mission->maxEnemyLevel]);
                $this->assertTrue($mission->isRepeatable());
            }
        }

        $this->assertCount(25, $catalog->all());
    }

    public function test_salvage_rewards_scale_with_tier_and_hours(): void
    {
        $catalog = new MissionCatalog;
        $first = $catalog->find('beacon-roads-salvage');
        $last = $catalog->find('the-uncharted-deep-salvage');

        $this->assertSame(2_000, $first->salvageGold(1));
        $this->assertSame(16_000, $first->salvageGold(8));
        $this->assertSame(160_000, $last->salvageGold(8));
        $this->assertSame(0, $first->victoryXp([]));

        $this->expectException(InvalidArgumentException::class);
        $first->salvageGold(3);
    }

    public function test_battle_rewards_rise_with_enemy_count_and_level(): void
    {
        $mission = (new MissionCatalog)->find('beacon-roads-battle');

        // Levels 1–5: +15% per ship beyond the first, +2% per level above 1 on each ship.
        $this->assertSame(100, $mission->victoryXp([1]));
        $this->assertSame(108, $mission->victoryXp([5]));
        $this->assertSame(130, $mission->victoryXp([1, 1, 1]));
        $this->assertSame(154, $mission->victoryXp([5, 5, 5]));
        $this->assertSame(1_540, $mission->victoryGold([5, 5, 5]));
    }

    public function test_battle_rewards_scale_with_tier(): void
    {
        $catalog = new MissionCatalog;

        $this->assertSame([100, 1_000], [$catalog->find('beacon-roads-battle')->victoryXp([1]), $catalog->find('beacon-roads-battle')->victoryGold([1])]);
        $this->assertSame([700, 7_000], [$catalog->find('squall-line-battle')->victoryXp([31]), $catalog->find('squall-line-battle')->victoryGold([31])]);

        $this->expectException(InvalidArgumentException::class);
        $catalog->find('beacon-roads-battle')->salvageGold(1);
    }

    public function test_battles_field_bigger_ships_more_often_in_deeper_subareas(): void
    {
        $catalog = new MissionCatalog;
        $battles = array_values(array_filter($catalog->all(), fn ($m) => $m->type === MissionType::Battle));
        $this->assertCount(10, $battles);

        $this->assertSame(['sloop' => 70, 'brig' => 25, 'frigate' => 5, 'galleon' => 0], $battles[0]->enemyShipWeights);
        $this->assertSame(['sloop' => 5, 'brig' => 10, 'frigate' => 30, 'galleon' => 55], $battles[9]->enemyShipWeights);

        // Each tier is at least as heavy as the one before: the weight of the bigger types never shrinks.
        $bigShare = fn ($mission) => $mission->enemyShipWeights['frigate'] + $mission->enemyShipWeights['galleon'];
        for ($i = 1; $i < 10; $i++) {
            $this->assertSame(100, array_sum($battles[$i]->enemyShipWeights));
            $this->assertLessThanOrEqual($battles[$i - 1]->enemyShipWeights['sloop'], $battles[$i]->enemyShipWeights['sloop']);
            $this->assertGreaterThanOrEqual($bigShare($battles[$i - 1]), $bigShare($battles[$i]));
            $this->assertGreaterThanOrEqual($battles[$i - 1]->enemyShipWeights['galleon'], $battles[$i]->enemyShipWeights['galleon']);
        }

        foreach ($catalog->all() as $mission) {
            if ($mission->type !== MissionType::Battle) {
                $this->assertSame([], $mission->enemyShipWeights);
            }
        }
    }

    public function test_enemy_ship_rolls_follow_the_weights(): void
    {
        $catalog = new MissionCatalog;
        $random = new Randomizer(new Mt19937(7));
        $counts = ['sloop' => 0, 'brig' => 0, 'frigate' => 0, 'galleon' => 0];

        for ($i = 0; $i < 2_000; $i++) {
            $counts[$catalog->find('beacon-roads-battle')->rollEnemyShipType($random)->value]++;
        }

        $this->assertSame(0, $counts['galleon']);
        $this->assertGreaterThan($counts['brig'], $counts['sloop']);
        $this->assertEqualsWithDelta(1_400, $counts['sloop'], 150);

        $this->assertInstanceOf(ShipType::class, $catalog->find('the-uncharted-deep-battle')->rollEnemyShipType($random));
        $this->expectException(InvalidArgumentException::class);
        $catalog->bossFor('lantern-sea')->rollEnemyShipType($random);
    }

    public function test_enemies_belong_to_the_opposing_faction(): void
    {
        $this->assertSame(ShipFaction::Pirate, ShipFaction::Naval->opponent());
        $this->assertSame(ShipFaction::Naval, ShipFaction::Pirate->opponent());

        $battle = (new MissionCatalog)->find('the-wreckfields-battle');
        $ships = new ShipCatalog;
        $random = new Randomizer(new Mt19937(3));

        for ($i = 0; $i < 50; $i++) {
            $this->assertSame(ShipFaction::Pirate, $ships->find($battle->rollEnemyShipDesignId(ShipFaction::Naval, $random))->faction);
            $this->assertSame(ShipFaction::Naval, $ships->find($battle->rollEnemyShipDesignId(ShipFaction::Pirate, $random))->faction);
        }

        $this->expectException(LogicException::class);
        ShipFaction::Ghost->opponent();
    }

    public function test_enemy_levels_stay_within_the_subarea_range(): void
    {
        $catalog = new MissionCatalog;
        $random = new Randomizer(new Mt19937(11));

        foreach ((new WorldCatalog)->subareas() as $subarea) {
            $battle = $catalog->find("{$subarea->id}-battle");
            $levels = [];

            for ($i = 0; $i < 200; $i++) {
                $levels[$battle->rollEnemyLevel($random)] = true;
            }

            ksort($levels);
            $this->assertSame(range($subarea->minLevel, $subarea->maxLevel), array_keys($levels));
        }

        $this->expectException(InvalidArgumentException::class);
        $catalog->bossFor('lantern-sea')->rollEnemyLevel($random);
    }

    public function test_battles_field_larger_fleets_in_deeper_subareas(): void
    {
        $catalog = new MissionCatalog;
        $battles = array_values(array_filter($catalog->all(), fn ($m) => $m->type === MissionType::Battle));

        $this->assertSame([1 => 90, 2 => 10, 3 => 0], $battles[0]->enemyFleetSizeWeights);
        $this->assertSame([1 => 5, 2 => 25, 3 => 70], $battles[9]->enemyFleetSizeWeights);

        for ($i = 1; $i < 10; $i++) {
            $this->assertSame(100, array_sum($battles[$i]->enemyFleetSizeWeights));
            $this->assertLessThanOrEqual($battles[$i - 1]->enemyFleetSizeWeights[1], $battles[$i]->enemyFleetSizeWeights[1]);
            $this->assertGreaterThanOrEqual($battles[$i - 1]->enemyFleetSizeWeights[3], $battles[$i]->enemyFleetSizeWeights[3]);
        }

        foreach ($catalog->all() as $mission) {
            if ($mission->type !== MissionType::Battle) {
                $this->assertSame([], $mission->enemyFleetSizeWeights);
            }
        }

        $random = new Randomizer(new Mt19937(9));
        $sizes = [1 => 0, 2 => 0, 3 => 0];
        for ($i = 0; $i < 2_000; $i++) {
            $sizes[$battles[0]->rollEnemyFleetSize($random)]++;
        }
        $this->assertSame(0, $sizes[3]);
        $this->assertEqualsWithDelta(1_800, $sizes[1], 100);

        $this->expectException(InvalidArgumentException::class);
        $catalog->bossFor('lantern-sea')->rollEnemyFleetSize($random);
    }

    public function test_each_sea_has_exactly_one_boss_that_appears_at_its_max_level(): void
    {
        $catalog = new MissionCatalog;

        foreach ((new WorldCatalog)->seas() as $sea) {
            $bosses = array_filter($catalog->all(), fn ($m) => $m->seaId === $sea->id && $m->type === MissionType::Boss);
            $this->assertCount(1, $bosses);
            $boss = $catalog->bossFor($sea->id);
            $this->assertFalse($boss->isRepeatable());

            $hasBoss = fn (int $level, array $done = []) => in_array($boss, $catalog->availableIn($sea->id, $level, $done), true);
            $this->assertFalse($hasBoss($sea->bossLevel - 1));
            $this->assertTrue($hasBoss($sea->bossLevel));
            $this->assertFalse($hasBoss($sea->bossLevel, [$boss->id]));
            $this->assertCount(4, $catalog->availableIn($sea->id, $sea->bossLevel - 1));
        }

        $this->assertSame(50, (new WorldCatalog)->findSea('far-horizon-sea')->bossLevel);
        $this->assertSame([], $catalog->availableIn('missing', 10));
    }
}
