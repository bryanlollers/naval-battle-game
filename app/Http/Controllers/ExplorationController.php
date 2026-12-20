<?php

namespace App\Http\Controllers;

use App\Actions\StartSalvage;
use App\Catalogs\BossCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\WorldCatalog;
use App\Data\MissionDefinition;
use App\Data\SeaDefinition;
use App\Data\SubareaDefinition;
use App\Enums\MissionType;
use App\Enums\SalvageShipSize;
use App\Models\Fleet;
use App\Models\Player;
use App\Models\SalvageShip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExplorationController extends Controller
{
    public function __construct(
        private WorldCatalog $world,
        private MissionCatalog $missions,
        private StartSalvage $salvageAction,
        private BossCatalog $bosses,
    ) {}

    public function world(): JsonResponse
    {
        return response()->json([
            'seas' => array_map(function (SeaDefinition $sea): array {
                $boss = $this->bosses->forSea($sea->id);

                return [
                    'id' => $sea->id,
                    'name' => $sea->name,
                    'description' => $sea->description,
                    'danger' => $sea->danger->value,
                    'minLevel' => $sea->entryLevel,
                    'maxLevel' => $sea->bossLevel,
                    'subareas' => array_map(fn (SubareaDefinition $subarea): array => [
                        'id' => $subarea->id,
                        'name' => $subarea->name,
                        'minLevel' => $subarea->minLevel,
                        'maxLevel' => $subarea->maxLevel,
                    ], $sea->subareas),
                    'missions' => array_map(fn (MissionDefinition $mission) => $this->mission($mission), $this->missions->repeatableIn($sea->id)),
                    'boss' => $boss === null ? null : [
                        'id' => $boss->id,
                        'missionId' => $boss->missionId,
                        'name' => $boss->name,
                        'description' => $boss->description,
                        'level' => $boss->flagship()->level,
                        'shipCount' => count($boss->combatants),
                        'sprite' => ['faction' => "boss-{$boss->id}", 'type' => $boss->flagship()->shipType->value],
                        'minLevel' => $boss->requiredLevel,
                        'xp' => $boss->xp,
                        'gold' => $boss->gold,
                    ],
                ];
            }, $this->world->seas()),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->exploration($request->user()->player));
    }

    public function startSalvage(Request $request, StartSalvage $salvage): JsonResponse
    {
        $data = $request->validate([
            'salvageShipId' => ['required', 'integer', 'min:1'],
            'missionId' => ['required', 'string', 'max:60'],
            'days' => ['required', 'integer'],
            'fleetId' => ['prohibited'],
        ]);
        $player = $request->user()->player;
        $salvage->execute($player, (int) $data['salvageShipId'], $data['missionId'], (int) $data['days']);

        return response()->json($this->exploration($player->refresh()), 201);
    }

    private function exploration(Player $player): array
    {
        $player->load('bossVictories');
        $defeated = $player->bossVictories->pluck('boss_id')->all();
        $finalBoss = $this->bosses->all()[array_key_last($this->bosses->all())];

        return [
            'gold' => $player->gold,
            'level' => $player->level,
            // Every boss is defeated: the base game is complete.
            'gameCompleted' => in_array($finalBoss->id, $defeated, true),
            // The unfinished battle to return to; a player has at most one.
            'activeBattleId' => $player->activeBattle()->value('id'),
            'currentDay' => $player->current_day,
            'fleets' => $player->fleets()->with('slots.ship')->get()
                ->map(fn (Fleet $fleet): array => $fleet->sailingSummary()),
            'salvageShips' => $player->salvageShips()->with('dispatch')->get()
                ->map(fn (SalvageShip $ship): array => $ship->summary($this->missions, $this->world)),
            'unlockedSeaIds' => array_values(array_map(
                fn (SeaDefinition $sea): string => $sea->id,
                array_filter($this->world->seas(), fn (SeaDefinition $sea): bool => $player->hasOpenedSea($sea)),
            )),
            'defeatedBossIds' => $defeated,
        ];
    }

    private function mission(MissionDefinition $mission): array
    {
        $salvage = $mission->type === MissionType::Salvage;

        return [
            'id' => $mission->id,
            'summary' => $mission->summary,
            'type' => $mission->type->value,
            'subareaId' => $mission->subareaId,
            'minEnemyLevel' => $salvage ? null : $mission->minEnemyLevel,
            'maxEnemyLevel' => $salvage ? null : $mission->maxEnemyLevel,
            'minLevel' => $this->salvageAction->minLevel($mission),
            // Salvage only: the gold each salvage ship size pays for each dispatch duration.
            'rewards' => $salvage ? array_merge(...array_map(fn (SalvageShipSize $size): array => array_map(fn (int $days): array => [
                'size' => $size->value,
                'days' => $days,
                'gold' => $mission->salvageGold($days, $size),
            ], MissionDefinition::SALVAGE_DAYS), SalvageShipSize::cases())) : [],
        ];
    }
}
