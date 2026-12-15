<?php

namespace App\Catalogs;

use App\Data\SeaDefinition;
use App\Data\SubareaDefinition;
use App\Enums\SeaDanger;

final readonly class WorldCatalog
{
    /** @var array<string, SeaDefinition> */
    private array $seas;

    /** @var array<string, SubareaDefinition> */
    private array $subareas;

    public function __construct()
    {
        // [sea id, sea name, [[subarea id, subarea name], [subarea id, subarea name]], danger, description]
        $definitions = [
            ['lantern-sea', 'The Lantern Sea', [['beacon-roads', 'Beacon Roads'], ['longwake-reach', 'Longwake Reach']], SeaDanger::Low, 'A sheltered coast lit by beacon towers, home to long patrol routes and quiet harbors. Every new captain begins here.'],
            ['trade-wind-sea', 'The Trade Wind Sea', [['whitecap-banks', 'Whitecap Banks'], ['crosswind-passage', 'Crosswind Passage']], SeaDanger::Moderate, 'Steady winds and busy merchant lanes thread between scattered islands.'],
            ['ironwater-sea', 'The Ironwater Sea', [['black-current', 'Black Current'], ['the-wreckfields', 'The Wreckfields']], SeaDanger::High, 'A crowded heart of reefs and rocky isles, littered with the wrecks of fleets that fought over it.'],
            ['stormglass-sea', 'The Stormglass Sea', [['squall-line', 'Squall Line'], ['thunderhead-reach', 'Thunderhead Reach']], SeaDanger::VeryHigh, 'Squalls sweep across these waters without warning, and thunderheads hang over its outer reaches.'],
            ['far-horizon-sea', 'The Far Horizon Sea', [['the-last-soundings', 'The Last Soundings'], ['the-uncharted-deep', 'The Uncharted Deep']], SeaDanger::Extreme, 'Open water at the edge of the known charts, where soundings run out and few captains return with maps.'],
        ];

        $seas = [];
        $subareas = [];
        $tier = 0;
        $predecessorId = null;

        foreach ($definitions as [$seaId, $seaName, $subareaDefinitions, $danger, $description]) {
            $seaSubareas = [];

            foreach ($subareaDefinitions as [$subareaId, $subareaName]) {
                $tier++;
                $subarea = new SubareaDefinition(
                    id: $subareaId,
                    name: $subareaName,
                    seaId: $seaId,
                    tier: $tier,
                    minLevel: ($tier - 1) * PlayerProgressionCatalog::LEVELS_PER_SUBAREA + 1,
                    maxLevel: $tier * PlayerProgressionCatalog::LEVELS_PER_SUBAREA,
                );
                $seaSubareas[] = $subarea;
                $subareas[$subareaId] = $subarea;
            }

            $seas[$seaId] = new SeaDefinition(
                id: $seaId,
                name: $seaName,
                description: $description,
                danger: $danger,
                entryLevel: $seaSubareas[0]->minLevel,
                bossLevel: end($seaSubareas)->maxLevel,
                predecessorId: $predecessorId,
                subareas: $seaSubareas,
            );
            $predecessorId = $seaId;
        }

        $this->seas = $seas;
        $this->subareas = $subareas;
    }

    /** @return list<SeaDefinition> */
    public function seas(): array
    {
        return array_values($this->seas);
    }

    public function findSea(string $id): ?SeaDefinition
    {
        return $this->seas[$id] ?? null;
    }

    /** @return list<SubareaDefinition> */
    public function subareas(): array
    {
        return array_values($this->subareas);
    }

    public function findSubarea(string $id): ?SubareaDefinition
    {
        return $this->subareas[$id] ?? null;
    }

    public function startingSea(): SeaDefinition
    {
        return $this->seas()[0];
    }

    /** The sea that this sea's boss victory opens, or null for the final sea. */
    public function successorOf(string $seaId): ?SeaDefinition
    {
        foreach ($this->seas as $sea) {
            if ($sea->predecessorId === $seaId) {
                return $sea;
            }
        }

        return null;
    }
}
