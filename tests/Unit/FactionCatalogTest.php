<?php

namespace Tests\Unit;

use App\Catalogs\FactionCatalog;
use App\Enums\ShipFaction;
use PHPUnit\Framework\TestCase;

class FactionCatalogTest extends TestCase
{
    public function test_it_lists_every_selectable_faction_with_its_badge_cell(): void
    {
        $factions = (new FactionCatalog)->all();

        $this->assertSame(
            ['crimson-corsairs', 'blackwake-brotherhood', 'violet-covenant', 'sapphire-marauders', 'emerald-reavers', 'royal-lion-armada'],
            array_column($factions, 'id'),
        );
        $this->assertSame([0, 1, 2, 3, 4, 5], array_column($factions, 'badge'));
        $this->assertSame(['pirate', 'pirate', 'pirate', 'pirate', 'pirate', 'naval'], array_column($factions, 'classification'));

        foreach ($factions as $faction) {
            $this->assertNotSame('', $faction['motto']);
            $this->assertNotSame('', $faction['description']);
        }
    }

    public function test_it_finds_a_selectable_faction(): void
    {
        $catalog = new FactionCatalog;

        $this->assertSame('Royal Lion Armada', $catalog->find(ShipFaction::RoyalLionArmada)['name']);
        $this->assertSame('Armada', $catalog->find(ShipFaction::RoyalLionArmada)['shortName']);

        $this->expectException(\LogicException::class);
        $catalog->find(ShipFaction::Ghost);
    }
}
