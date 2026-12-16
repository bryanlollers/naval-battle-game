<?php

namespace App\Catalogs;

use App\Data\ShipDesign;
use App\Enums\ShipFaction;
use App\Enums\ShipType;

final readonly class ShipCatalog
{
    private const VISUAL_DESCRIPTIONS = [
        'sloop' => 'A nimble single-masted sloop with a light deck gun.',
        'brig' => 'A two-masted brig with a single row of gunports.',
        'frigate' => 'A three-masted frigate with a long gun deck.',
        'galleon' => 'A towering galleon with tiered gun decks and a lantern-lit sterncastle.',
    ];

    private const DREADTIDE_DESCRIPTIONS = [
        'sloop' => 'A translucent cutter with a torn sail and a pale wake.',
        'brig' => 'A two-masted wreck with broken spars and blue light behind its gunports.',
        'frigate' => 'A frost-pale broadside ship with ragged canvas and an exposed ribbed stern.',
        'galleon' => 'A spectral flagship with shattered galleries and torn sails hanging from ghostly rigging.',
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
                    name: $faction->shortName().' '.$type->label(),
                    type: $type,
                    faction: $faction,
                    role: $role,
                    visualDescription: $faction === ShipFaction::DreadtideLegion
                        ? self::DREADTIDE_DESCRIPTIONS[$type->value]
                        : self::VISUAL_DESCRIPTIONS[$type->value].' It flies the colors of the '.$faction->label().'.',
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
