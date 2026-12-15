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
        1 => [70, 30, 0],
        2 => [55, 40, 5],
        3 => [45, 40, 15],
        4 => [35, 45, 20],
        5 => [25, 45, 30],
        6 => [20, 45, 35],
        7 => [15, 40, 45],
        8 => [10, 35, 55],
        9 => [5, 30, 65],
        10 => [5, 25, 70],
    ];

    /** @var array<string, MissionDefinition> */
    private array $missions;

    public function __construct(private WorldCatalog $world = new WorldCatalog)
    {
        $missions = [];

        foreach ($world->seas() as $sea) {
            foreach ($sea->subareas as $subarea) {
                foreach ([MissionType::Salvage, MissionType::Battle] as $type) {
                    $mission = new MissionDefinition(
                        id: "{$subarea->id}-{$type->value}",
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
