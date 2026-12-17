<?php

namespace Tests\Unit;

use App\Catalogs\CharacterCatalog;
use App\Enums\ShipFaction;
use PHPUnit\Framework\TestCase;

class CharacterCatalogTest extends TestCase
{
    public function test_every_faction_has_a_full_roster_ending_with_its_boss(): void
    {
        $catalog = new CharacterCatalog;

        foreach (ShipFaction::cases() as $faction) {
            $roster = $catalog->forFaction($faction);

            $this->assertCount(CharacterCatalog::PER_FACTION, $roster);
            $this->assertSame(range(0, CharacterCatalog::PER_FACTION - 1), array_column($roster, 'position'));
            $this->assertSame([...array_fill(0, CharacterCatalog::PER_FACTION - 1, false), true], array_column($roster, 'boss'));
            $this->assertSame([$faction->value], array_values(array_unique(array_column($roster, 'faction'))));
        }
    }

    public function test_every_captain_has_portraits(): void
    {
        $public = dirname(__DIR__, 2).'/public/characters';

        foreach ((new CharacterCatalog)->all() as $captain) {
            $this->assertFileExists("{$public}/{$captain['id']}.webp");
            $this->assertFileExists("{$public}/small/{$captain['id']}.webp");
        }
    }

    public function test_ids_and_names_are_unique(): void
    {
        $captains = (new CharacterCatalog)->all();

        $this->assertCount(CharacterCatalog::PER_FACTION * count(ShipFaction::cases()), $captains);
        $this->assertSame(array_column($captains, 'id'), array_unique(array_column($captains, 'id')));
        $this->assertSame(array_column($captains, 'name'), array_unique(array_column($captains, 'name')));
    }

    public function test_it_finds_bosses_and_captains(): void
    {
        $catalog = new CharacterCatalog;

        $this->assertSame('Grand Admiral Leopold Ravensworth', $catalog->boss(ShipFaction::RoyalLionArmada)['name']);
        $this->assertSame('royal-lion-armada-10', $catalog->boss(ShipFaction::RoyalLionArmada)['id']);
        $this->assertSame('Scarlet Vane', $catalog->find('crimson-corsairs-2')['name']);
    }
}
