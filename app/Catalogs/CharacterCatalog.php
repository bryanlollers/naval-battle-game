<?php

namespace App\Catalogs;

use App\Enums\ShipFaction;
use LogicException;

/**
 * Every faction's roster of PER_FACTION captains. The last captain of each roster is the faction boss. Each captain's
 * portrait is public/characters/{id}.webp (PORTRAIT_SIZE px), with a 256px copy in public/characters/small.
 * The source sheets the portraits were cut from are in public/characters/sheets.
 */
final readonly class CharacterCatalog
{
    public const PER_FACTION = 10;

    public const PORTRAIT_SIZE = 512;

    /** Captain names per faction, in roster order. The last one is the boss. */
    private const ROSTERS = [
        'crimson-corsairs' => [
            'Rafe Corvane', 'Scarlet Vane', 'One-Eye Malrick', 'Tobiah Reddock', 'Garrick Holt',
            'Mara Bloodsail', 'The Hooded Saint', 'Dorian Kesh', 'Lucan Vey', 'Varrick the Red Tide',
        ],
        'blackwake-brotherhood' => [
            'Bram Kettle', 'Nell Ashgrave', 'Corin Blacktar', 'Jago Marr', 'Hask Dunmore',
            'Silas Crowe', 'Ysolde Pike', 'Old Mortlake', 'Grend Hollow', 'Abaddon Blackwake',
        ],
        'violet-covenant' => [
            'Cassius Vellan', 'Lian Sorrow', 'Ruk Varga', 'Kaito Venn', 'Edric Mourne',
            'Seraphine Lark', 'Ilya Draven', 'Tarquin Bale', 'Viktor Sallow', 'Lucien Nightveil',
        ],
        'sapphire-marauders' => [
            'Finn Calloway', 'Aiyana Stormeye', 'Dax Rourke', 'Harlan Brine', 'Mateo Sable',
            'Kira Wavecrest', 'Borin Hask', 'Jonah Reefborn', 'Cutter Vance', 'Thane Deepwater',
        ],
        'emerald-reavers' => [
            'Ronan Thorne', 'Isla Fernwake', 'Gideon Moss', 'Kwame Driftwood', 'Ashby Quell',
            'Rory Brackwater', 'Zola Mangrove', 'Aldous Greaves', 'Teodor Vane', 'Cormac Verdane',
        ],
        'royal-lion-armada' => [
            'Commodore Aldric Hale', 'Captain Edmund Stroud', 'Captain Eleanor Vance', 'Commodore Roderick Graves', 'Captain Percival Lyle',
            'Captain Helena Ashford', 'Captain Gareth Blackmoor', 'Commodore Ambrose Kell', 'Captain Thomas Wexley', 'Grand Admiral Leopold Ravensworth',
        ],
        'dreadtide-legion' => [
            'The Pale Purser', 'Bonejaw Harrow', 'Lady Brine', 'Gill-Captain Varn', 'Drowned Obed',
            'Weeping Moll', 'Ironrib Skarr', 'The Lantern Wraith', 'Captain Saltrot', 'Thalassor the Drowned King',
        ],
    ];

    /**
     * id: unique across all factions, and the portrait's file name. position: place in the roster, from 0.
     *
     * @return list<array{id: string, faction: string, name: string, position: int, boss: bool}>
     */
    public function all(): array
    {
        return array_merge(...array_map(fn (ShipFaction $faction) => $this->forFaction($faction), ShipFaction::cases()));
    }

    /** @return list<array{id: string, faction: string, name: string, position: int, boss: bool}> */
    public function forFaction(ShipFaction $faction): array
    {
        $names = self::ROSTERS[$faction->value] ?? throw new LogicException("Faction [{$faction->value}] has no captain roster.");

        return array_map(fn (string $name, int $position) => [
            'id' => "{$faction->value}-".($position + 1),
            'faction' => $faction->value,
            'name' => $name,
            'position' => $position,
            'boss' => $position === self::PER_FACTION - 1,
        ], $names, array_keys($names));
    }

    /** @return array{id: string, faction: string, name: string, position: int, boss: bool} */
    public function boss(ShipFaction $faction): array
    {
        return $this->forFaction($faction)[self::PER_FACTION - 1];
    }

    /** @return array{id: string, faction: string, name: string, position: int, boss: bool} */
    public function find(string $id): array
    {
        $entries = array_column($this->all(), null, 'id');

        return $entries[$id] ?? throw new LogicException("Captain [{$id}] has no catalog entry.");
    }
}
