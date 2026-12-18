<?php

namespace App\Http\Controllers;

use App\Actions\CollectSalvage;
use App\Catalogs\ChallengeCatalog;
use App\Catalogs\FactionCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\WorldCatalog;
use App\Data\ChallengeDefinition;
use App\Data\ChallengeShip;
use App\Enums\ShipFaction;
use App\Models\Fleet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChallengeController extends Controller
{
    /**
     * Every faction with its captains, their preset fleets and rewards, in faction catalog order. The same for every
     * player, so the client fetches it once.
     */
    public function roster(FactionCatalog $factions, ChallengeCatalog $challenges): JsonResponse
    {
        return response()->json([
            'factions' => array_map(fn (array $faction) => [
                ...$faction,
                'captains' => array_map(
                    fn (ChallengeDefinition $challenge) => self::captain($challenge),
                    $challenges->forFaction(ShipFaction::from($faction['id'])),
                ),
            ], $factions->all()),
        ]);
    }

    public function index(
        Request $request,
        ChallengeCatalog $challenges,
        CollectSalvage $collect,
        MissionCatalog $missions,
        WorldCatalog $world,
    ): JsonResponse {
        $player = $request->user()->player;
        // Fleets back from salvage come home (and pay) first, so they show as ready to sail.
        $collect->execute($player);
        $player->refresh()->load('challengeVictories');

        return response()->json([
            'gold' => $player->gold,
            // The unfinished battle to return to; a player has at most one.
            'activeBattleId' => $player->activeBattle()->value('id'),
            'fleets' => $player->fleets()->with(['slots.ship', 'salvageDispatch'])->get()
                ->map(fn (Fleet $fleet): array => $fleet->sailingSummary($missions, $world)),
            'unlockedCaptainIds' => array_values(array_map(
                fn (ChallengeDefinition $challenge): string => $challenge->captainId,
                array_filter($challenges->all(), fn (ChallengeDefinition $challenge): bool => $player->canChallenge($challenge)),
            )),
            'defeatedCaptainIds' => $player->challengeVictories->pluck('captain_id')->values()->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function captain(ChallengeDefinition $challenge): array
    {
        return [
            'captainId' => $challenge->captainId,
            'faction' => $challenge->faction->value,
            'name' => $challenge->name,
            'position' => $challenge->position,
            'boss' => $challenge->boss,
            'tier' => $challenge->tier,
            'level' => $challenge->level(),
            'xp' => $challenge->xp,
            'gold' => $challenge->gold,
            'replayXp' => $challenge->replayXp(),
            'replayGold' => $challenge->replayGold(),
            'ships' => array_map(fn (ChallengeShip $ship) => [
                'name' => $ship->name,
                'designId' => $ship->loadout->designId,
                'shipType' => $ship->shipType->value,
                'level' => $ship->loadout->level,
            ], $challenge->ships),
        ];
    }
}
