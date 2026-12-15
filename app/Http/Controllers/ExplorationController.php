<?php

namespace App\Http\Controllers;

use App\Actions\CollectSalvage;
use App\Actions\StartSalvage;
use App\Catalogs\MissionCatalog;
use App\Catalogs\WorldCatalog;
use App\Data\MissionDefinition;
use App\Data\SeaDefinition;
use App\Data\SubareaDefinition;
use App\Enums\MissionType;
use App\Models\Fleet;
use App\Models\FleetSlot;
use App\Models\Player;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExplorationController extends Controller
{
    public function __construct(
        private WorldCatalog $world,
        private MissionCatalog $missions,
        private CollectSalvage $collect,
        private StartSalvage $salvageAction,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $player = $request->user()->player;
        $this->collect->execute($player);

        return response()->json($this->exploration($player));
    }

    public function startSalvage(Request $request, StartSalvage $salvage): JsonResponse
    {
        $data = $request->validate([
            'fleetId' => ['required', 'integer', 'min:1'],
            'missionId' => ['required', 'string', 'max:60'],
            'hours' => ['required', 'integer'],
        ]);
        $player = $request->user()->player;
        $salvage->execute($player, (int) $data['fleetId'], $data['missionId'], (int) $data['hours']);

        return response()->json($this->exploration($player->refresh()), 201);
    }

    /** Every sea with the missions offered there, and the player's fleets with any salvage they are away on. */
    private function exploration(Player $player): array
    {
        return [
            'gold' => $player->gold,
            // The unfinished battle to return to; a player has at most one.
            'activeBattleId' => $player->activeBattle()->value('id'),
            'fleets' => $player->fleets()->with(['slots.ship', 'salvageDispatch'])->get()->map(fn (Fleet $fleet): array => [
                'id' => $fleet->id,
                'name' => $fleet->name,
                'ships' => $fleet->slots->map(fn (FleetSlot $slot): array => [
                    'id' => $slot->ship->id,
                    'name' => $slot->ship->name,
                    // Destroyed in battle: the ship cannot sail until this time.
                    'repairCompletesAt' => $slot->ship->isUnderRepair() ? $slot->ship->repair_completes_at->toIso8601String() : null,
                ])->values(),
                'salvage' => $fleet->salvageDispatch?->summary($this->missions, $this->world),
            ]),
            'seas' => array_map(function (SeaDefinition $sea) use ($player): array {
                $unlocked = $player->hasOpenedSea($sea);

                return [
                    'id' => $sea->id,
                    'name' => $sea->name,
                    'description' => $sea->description,
                    'danger' => $sea->danger->value,
                    'minLevel' => $sea->entryLevel,
                    'maxLevel' => $sea->bossLevel,
                    'unlocked' => $unlocked,
                    'subareas' => array_map(fn (SubareaDefinition $subarea): array => [
                        'id' => $subarea->id,
                        'name' => $subarea->name,
                        'minLevel' => $subarea->minLevel,
                        'maxLevel' => $subarea->maxLevel,
                    ], $sea->subareas),
                    'missions' => $unlocked
                        ? array_map(fn (MissionDefinition $mission) => $this->mission($mission, $player), $this->missions->availableIn($sea->id, $player->level))
                        : [],
                ];
            }, $this->world->seas()),
        ];
    }

    private function mission(MissionDefinition $mission, Player $player): array
    {
        $salvage = $mission->type === MissionType::Salvage;
        // Salvage and battle missions need their subarea's minimum level; the boss is listed only once it is reached.
        $minLevel = $mission->subareaId === null ? null : $this->salvageAction->minLevel($mission);

        return [
            'id' => $mission->id,
            'summary' => $mission->summary,
            'type' => $mission->type->value,
            'subareaId' => $mission->subareaId,
            'minEnemyLevel' => $salvage ? null : $mission->minEnemyLevel,
            'maxEnemyLevel' => $salvage ? null : $mission->maxEnemyLevel,
            // The player level needed to start it, and whether the player has it.
            'minLevel' => $minLevel,
            'levelReached' => $minLevel === null || $player->level >= $minLevel,
            // Salvage only: each dispatch duration and the gold it pays.
            'durations' => $salvage ? array_map(fn (int $hours): array => [
                'hours' => $hours,
                'gold' => $mission->salvageGold($hours),
            ], MissionDefinition::SALVAGE_HOURS) : [],
        ];
    }
}
