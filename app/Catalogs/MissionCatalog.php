<?php

namespace App\Catalogs;

use App\Data\MissionDefinition;
use App\Enums\MissionType;
use App\Enums\ShipType;

final readonly class MissionCatalog
{
    /**
     * Percent chance of each enemy ship type in battles, by subarea tier: [sloop, brig, frigate, galleon].
     * Deeper subareas field bigger ships more often. Provisional balancing values.
     */
    public const ENEMY_SHIP_WEIGHTS = [
        1 => [70, 25, 5, 0],
        2 => [55, 30, 15, 0],
        3 => [45, 35, 15, 5],
        4 => [35, 35, 20, 10],
        5 => [25, 35, 25, 15],
        6 => [20, 30, 30, 20],
        7 => [15, 25, 35, 25],
        8 => [10, 20, 35, 35],
        9 => [5, 15, 35, 45],
        10 => [5, 10, 30, 55],
    ];

    /**
     * Percent chance of each enemy fleet size in battles, by subarea tier: [1 ship, 2 ships, 3 ships].
     * Deeper subareas field larger fleets more often. Provisional balancing values.
     */
    public const ENEMY_FLEET_SIZE_WEIGHTS = [
        1 => [90, 10, 0],
        2 => [70, 28, 2],
        3 => [50, 40, 10],
        4 => [35, 45, 20],
        5 => [25, 45, 30],
        6 => [20, 45, 35],
        7 => [15, 40, 45],
        8 => [10, 35, 55],
        9 => [5, 30, 65],
        10 => [5, 25, 70],
    ];

    /** One-line summary of each mission, by mission id. */
    public const SUMMARIES = [
        'lantern-sea-boss' => 'Put out the dark flagship that has been snuffing the beacon lights.',
        'trade-wind-sea-boss' => 'Sink the corsair admiral who taxes every ship riding the trade winds.',
        'ironwater-sea-boss' => 'Challenge the iron-hulled warlord who rules the wreck-strewn heart of the seas.',
        'stormglass-sea-boss' => 'Hunt down the storm-born flagship that sails at the eye of every squall.',
        'far-horizon-sea-boss' => 'Meet the legend waiting beyond the edge of every chart.',
        'whitecap-banks-salvage' => 'Pick through hulls broken on the sandbanks by heavy surf.',
        'whitecap-banks-battle' => 'Clear the banks of the corsairs hiding among the shoals.',
        'crosswind-passage-salvage' => 'Recover cargo from merchantmen that foundered in the shifting winds.',
        'crosswind-passage-battle' => "Break the blockade choking the passage's merchant lanes.",
        'the-last-soundings-salvage' => 'Raise relics from the last waters any chart has measured.',
        'the-last-soundings-battle' => 'Turn back the fleets that patrol the edge of the known seas.',
        'the-uncharted-deep-salvage' => 'Bring back riches from wrecks no living captain has charted.',
        'the-uncharted-deep-battle' => 'Confront the strongest fleets sailing beyond every map.',
        'black-current-salvage' => 'Drag up what the current has pulled down among the rocky isles.',
        'black-current-battle' => 'Ambush the warships riding the current through the islands.',
        'the-wreckfields-salvage' => 'Strip the graveyard of fallen fleets for anything still worth gold.',
        'the-wreckfields-battle' => 'Fight off the scavenger fleets that claim the wrecks as their own.',
        'beacon-roads-salvage' => 'Comb the shallows below the beacon towers for cargo lost in the fog.',
        'beacon-roads-battle' => 'Drive off the raiders preying on ships that follow the beacon lights.',
        'longwake-reach-salvage' => 'Haul up the scattered wreckage of a convoy that never reached port.',
        'longwake-reach-battle' => 'Run down the privateers shadowing the long patrol routes.',
        'squall-line-salvage' => 'Gather what the squalls scattered across the open water.',
        'squall-line-battle' => 'Hold your line against squadrons that strike under cover of the storm.',
        'thunderhead-reach-salvage' => 'Search the lightning-struck hulls drifting beneath the thunderheads.',
        'thunderhead-reach-battle' => 'Face the storm-hardened fleets that guard the outer reach.',
    ];

    /** @var array<string, MissionDefinition> */
    private array $missions;

    public function __construct(private WorldCatalog $world = new WorldCatalog)
    {
        $missions = [];

        foreach ($world->seas() as $sea) {
            foreach ($sea->subareas as $subarea) {
                foreach ([MissionType::Salvage, MissionType::Battle] as $type) {
                    $id = "{$subarea->id}-{$type->value}";
                    $mission = new MissionDefinition(
                        id: $id,
                        summary: self::SUMMARIES[$id],
                        type: $type,
                        seaId: $sea->id,
                        subareaId: $subarea->id,
                        tier: $subarea->tier,
                        minEnemyLevel: $subarea->minLevel,
                        maxEnemyLevel: $subarea->maxLevel,
                        enemyShipWeights: $type === MissionType::Battle ? self::enemyShipWeights($subarea->tier) : [],
                        enemyFleetSizeWeights: $type === MissionType::Battle ? self::enemyFleetSizeWeights($subarea->tier) : [],
                    );
                    $missions[$mission->id] = $mission;
                }
            }

            $last = $sea->subareas[array_key_last($sea->subareas)];
            $boss = new MissionDefinition(
                id: "{$sea->id}-boss",
                summary: self::SUMMARIES["{$sea->id}-boss"],
                type: MissionType::Boss,
                seaId: $sea->id,
                subareaId: null,
                tier: $last->tier,
                minEnemyLevel: $sea->bossLevel,
                maxEnemyLevel: $sea->bossLevel,
            );
            $missions[$boss->id] = $boss;
        }

        $this->missions = $missions;
    }

    /** @return array<string, int> */
    private static function enemyShipWeights(int $tier): array
    {
        $types = [ShipType::Sloop, ShipType::Brig, ShipType::Frigate, ShipType::Galleon];

        return array_combine(array_map(fn (ShipType $type) => $type->value, $types), self::ENEMY_SHIP_WEIGHTS[$tier]);
    }

    /** @return array<int, int> */
    private static function enemyFleetSizeWeights(int $tier): array
    {
        return array_combine(
            range(MissionDefinition::BATTLE_MIN_ENEMIES, MissionDefinition::BATTLE_MAX_ENEMIES),
            self::ENEMY_FLEET_SIZE_WEIGHTS[$tier],
        );
    }

    /** @return list<MissionDefinition> */
    public function all(): array
    {
        return array_values($this->missions);
    }

    public function find(string $id): ?MissionDefinition
    {
        return $this->missions[$id] ?? null;
    }

    public function bossFor(string $seaId): ?MissionDefinition
    {
        return $this->missions["{$seaId}-boss"] ?? null;
    }

    /**
     * Missions listed for a sea. The boss appears once the player reaches the sea's maximum level
     * and disappears after its first victory.
     *
     * @param  list<string>  $completedMissionIds
     * @return list<MissionDefinition>
     */
    public function availableIn(string $seaId, int $playerLevel, array $completedMissionIds = []): array
    {
        $sea = $this->world->findSea($seaId);

        if ($sea === null) {
            return [];
        }

        return array_values(array_filter(
            $this->missions,
            fn (MissionDefinition $mission) => $mission->seaId === $seaId && ($mission->isRepeatable()
                || ($playerLevel >= $sea->bossLevel && ! in_array($mission->id, $completedMissionIds, true))),
        ));
    }
}
