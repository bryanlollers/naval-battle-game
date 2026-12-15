<?php

namespace App\Catalogs;

use App\Data\ShipDesign;
use App\Enums\ShipFaction;
use App\Enums\ShipType;

final readonly class ShipCatalog
{
    private const VISUAL_DESCRIPTIONS = [
        'sloop' => [
            'naval' => 'A narrow patrol hull with cream sails and a blue pennant.',
            'pirate' => 'A tar-dark hull with a single patched red sail.',
            'ghost' => 'A translucent cutter with a torn sail and a pale wake.',
        ],
        'brig' => [
            'naval' => 'A two-masted escort with clean gunports and gold trim.',
            'pirate' => 'A low raider with black sails and weathered red gunport lids.',
            'ghost' => 'A two-masted wreck with broken spars and blue light behind its gunports.',
        ],
        'frigate' => [
            'naval' => 'A long gun deck beneath cream sails and a heraldic stern.',
            'pirate' => 'A captured warship with scored planking and mismatched black sails.',
            'ghost' => 'A frost-pale broadside ship with ragged canvas and an exposed ribbed stern.',
        ],
        'galleon' => [
            'naval' => 'A high-stern flagship with tiered decks and gilded galleries.',
            'pirate' => 'A dark flagship with deep red canvas and a towering sterncastle.',
            'ghost' => 'A spectral flagship with shattered galleries and torn sails hanging from ghostly rigging.',
        ],
    ];

    /** @var array<string, ShipDesign> */
    private array $designs;

    public function __construct()
    {
        $designs = [];

        foreach (ShipType::cases() as $type) {
            $baseStats = $type->baseStats();
            $role = $type->role();

            foreach (ShipFaction::cases() as $faction) {
                $id = $faction->value.'-'.$type->value;
                $designs[$id] = new ShipDesign(
                    id: $id,
                    name: $faction->label().' '.$type->label(),
                    type: $type,
                    faction: $faction,
                    role: $role,
                    visualDescription: self::VISUAL_DESCRIPTIONS[$type->value][$faction->value],
                    baseStats: $baseStats,
                );
            }
        }

        $this->designs = $designs;
    }

    /** @return list<ShipDesign> */
    public function all(): array
    {
        return array_values($this->designs);
    }

    public function find(string $id): ?ShipDesign
    {
        return $this->designs[$id] ?? null;
    }
}
