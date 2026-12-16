<?php

namespace App\Catalogs;

use App\Enums\ShipFaction;
use LogicException;

/**
 * Narrative identity of every faction, selectable or not. Factions are cosmetic only: nothing here may affect combat or
 * progression.
 */
final readonly class FactionCatalog
{
    private const FACTIONS = [
        'crimson-corsairs' => [
            'badge' => 0,
            'classification' => 'pirate',
            'motto' => 'Blood and plunder.',
            'description' => 'Ruthless raiders feared for their aggression and relentless pursuit of wealth. The Crimson Corsairs embrace the traditional pirate lifestyle, seeking fortune, glory, and notoriety across the seas.',
        ],
        'blackwake-brotherhood' => [
            'badge' => 1,
            'classification' => 'pirate',
            'motto' => 'Leave nothing in our wake.',
            'description' => 'An infamous brotherhood of outlaws notorious for intimidation and merciless tactics. Their dark sails have become a symbol of dread among merchants and rival pirate crews.',
        ],
        'violet-covenant' => [
            'badge' => 2,
            'classification' => 'pirate',
            'motto' => 'Fortune favors cunning.',
            'description' => 'A calculating alliance of pirates who value deception, influence, and strategic superiority. The Violet Covenant relies on cunning leadership and carefully orchestrated schemes to expand its reputation.',
        ],
        'sapphire-marauders' => [
            'badge' => 3,
            'classification' => 'pirate',
            'motto' => 'The open sea is ours.',
            'description' => 'Fearless ocean raiders renowned for their seamanship and mastery of open waters. The Sapphire Marauders embrace freedom, exploration, and the unpredictable nature of life at sea.',
        ],
        'emerald-reavers' => [
            'badge' => 4,
            'classification' => 'pirate',
            'motto' => 'Take what the tides provide.',
            'description' => 'Resourceful pirates operating from hidden coves and remote island strongholds. The Emerald Reavers are known for their adaptability, resilience, and ability to thrive beyond established trade routes.',
        ],
        'royal-lion-armada' => [
            'badge' => 5,
            'classification' => 'naval',
            'motto' => 'Order upon the seas.',
            'description' => 'A disciplined royal military fleet dedicated to maritime sovereignty, the protection of trade routes, and the suppression of piracy. The Royal Lion Armada represents authority, duty, and naval prestige.',
        ],
        'dreadtide-legion' => [
            'badge' => 6,
            'classification' => 'undead',
            'motto' => 'The drowned remember.',
            'description' => 'A spectral armada of ships and crews claimed by the deep, risen beneath a pale moon. The Dreadtide Legion sails without wind or mercy, appearing without warning to drag the living down to join its ranks.',
        ],
    ];

    /**
     * badge: the faction's cell in public/assets/factions/faction-selection-icons.webp, read left to right, top to bottom.
     *
     * @return list<array{id: string, name: string, shortName: string, badge: int, classification: string, motto: string, description: string, selectable: bool}>
     */
    public function all(): array
    {
        return array_map(fn (ShipFaction $faction) => [
            'id' => $faction->value,
            'name' => $faction->label(),
            'shortName' => $faction->shortName(),
            ...self::FACTIONS[$faction->value],
            'selectable' => $faction->isSelectable(),
        ], ShipFaction::cases());
    }

    /** @return list<array{id: string, name: string, shortName: string, badge: int, classification: string, motto: string, description: string, selectable: bool}> The factions a new player may join. */
    public function selectable(): array
    {
        return array_values(array_filter($this->all(), fn (array $faction) => $faction['selectable']));
    }

    /** @return array{id: string, name: string, shortName: string, badge: int, classification: string, motto: string, description: string, selectable: bool} */
    public function find(ShipFaction $faction): array
    {
        $entries = array_column($this->all(), null, 'id');

        return $entries[$faction->value] ?? throw new LogicException("Faction [{$faction->value}] has no catalog entry.");
    }
}
