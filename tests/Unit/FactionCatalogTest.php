<?php

namespace Tests\Unit;

use App\Catalogs\FactionCatalog;
use App\Enums\ShipFaction;
use PHPUnit\Framework\TestCase;

class FactionCatalogTest extends TestCase
{
    public function test_it_lists_every_faction_with_its_badge_cell(): void
    {
        $factions = (new FactionCatalog)->all();

        $this->assertSame(
            ['crimson-corsairs', 'blackwake-brotherhood', 'violet-covenant', 'sapphire-marauders', 'emerald-reavers', 'royal-lion-armada', 'dreadtide-legion'],
            array_column($factions, 'id'),
        );
        $this->assertSame([0, 1, 2, 3, 4, 5, 6], array_column($factions, 'badge'));
        $this->assertSame(['pirate', 'pirate', 'pirate', 'pirate', 'pirate', 'naval', 'undead'], array_column($factions, 'classification'));
        $this->assertSame([true, true, true, true, true, true, false], array_column($factions, 'selectable'));

        foreach ($factions as $faction) {
            $this->assertNotSame('', $faction['motto']);
            $this->assertNotSame('', $faction['description']);
        }
    }

    public function test_only_playable_factions_are_selectable(): void
    {
        $this->assertNotContains('dreadtide-legion', array_column((new FactionCatalog)->selectable(), 'id'));
        $this->assertCount(6, (new FactionCatalog)->selectable());
    }

    public function test_it_finds_any_faction(): void
    {
        $catalog = new FactionCatalog;

        $this->assertSame('Royal Lion Armada', $catalog->find(ShipFaction::RoyalLionArmada)['name']);
        $this->assertSame('Armada', $catalog->find(ShipFaction::RoyalLionArmada)['shortName']);
        $this->assertSame('Dreadtide Legion', $catalog->find(ShipFaction::DreadtideLegion)['name']);
        $this->assertSame(6, $catalog->find(ShipFaction::DreadtideLegion)['badge']);
    }
}
