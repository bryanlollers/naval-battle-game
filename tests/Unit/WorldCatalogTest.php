<?php

namespace Tests\Unit;

use App\Catalogs\WorldCatalog;
use PHPUnit\Framework\TestCase;

class WorldCatalogTest extends TestCase
{
    public function test_it_lists_five_seas_in_order_with_entry_and_boss_levels_and_predecessors(): void
    {
        $actual = array_map(
            fn ($sea) => [$sea->id, $sea->name, $sea->entryLevel, $sea->bossLevel, $sea->predecessorId],
            (new WorldCatalog)->seas(),
        );

        $this->assertSame([
            ['lantern-sea', 'The Lantern Sea', 1, 10, null],
            ['trade-wind-sea', 'The Trade Wind Sea', 11, 20, 'lantern-sea'],
            ['ironwater-sea', 'The Ironwater Sea', 21, 30, 'trade-wind-sea'],
            ['stormglass-sea', 'The Stormglass Sea', 31, 40, 'ironwater-sea'],
            ['far-horizon-sea', 'The Far Horizon Sea', 41, 50, 'stormglass-sea'],
        ], $actual);
    }

    public function test_it_defines_ten_contiguous_subarea_bands_with_tiers(): void
    {
        $actual = array_map(
            fn ($s) => [$s->id, $s->name, $s->seaId, $s->tier, $s->minLevel, $s->maxLevel],
            (new WorldCatalog)->subareas(),
        );

        $this->assertSame([
            ['beacon-roads', 'Beacon Roads', 'lantern-sea', 1, 1, 5],
            ['longwake-reach', 'Longwake Reach', 'lantern-sea', 2, 6, 10],
            ['whitecap-banks', 'Whitecap Banks', 'trade-wind-sea', 3, 11, 15],
            ['crosswind-passage', 'Crosswind Passage', 'trade-wind-sea', 4, 16, 20],
            ['black-current', 'Black Current', 'ironwater-sea', 5, 21, 25],
            ['the-wreckfields', 'The Wreckfields', 'ironwater-sea', 6, 26, 30],
            ['squall-line', 'Squall Line', 'stormglass-sea', 7, 31, 35],
            ['thunderhead-reach', 'Thunderhead Reach', 'stormglass-sea', 8, 36, 40],
            ['the-last-soundings', 'The Last Soundings', 'far-horizon-sea', 9, 41, 45],
            ['the-uncharted-deep', 'The Uncharted Deep', 'far-horizon-sea', 10, 46, 50],
        ], $actual);
    }

    public function test_lookups_and_successors(): void
    {
        $catalog = new WorldCatalog;

        $this->assertSame('lantern-sea', $catalog->startingSea()->id);
        $this->assertSame('ironwater-sea', $catalog->findSea('ironwater-sea')?->id);
        $this->assertNull($catalog->findSea('missing'));
        $this->assertSame('squall-line', $catalog->findSubarea('squall-line')?->id);
        $this->assertNull($catalog->findSubarea('missing'));
        $this->assertSame('trade-wind-sea', $catalog->successorOf('lantern-sea')?->id);
        $this->assertNull($catalog->successorOf('far-horizon-sea'));
    }
}
