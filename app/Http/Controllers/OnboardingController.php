<?php

namespace App\Http\Controllers;

use App\Actions\CompleteOnboarding;
use App\Catalogs\FactionCatalog;
use App\Enums\ShipFaction;
use App\Models\Player;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class OnboardingController extends Controller
{
    /** The factions a new player may join. */
    public function factions(FactionCatalog $factions): JsonResponse
    {
        return response()->json(['factions' => $factions->selectable()]);
    }

    public function store(Request $request, CompleteOnboarding $onboarding): Response
    {
        $request->merge(['name' => Player::normalizeName($request->input('name'))]);
        $data = $request->validate([
            'name' => Player::NAME_RULES,
            'faction' => ['required', Rule::in(array_map(fn (ShipFaction $faction) => $faction->value, ShipFaction::selectable()))],
            'confirmed' => ['accepted'],
        ], [
            ...Player::NAME_MESSAGES,
            'confirmed.accepted' => 'Confirm your player name and faction to continue.',
        ]);

        $onboarding->execute($request->user(), $data['name'], ShipFaction::from($data['faction']));

        return response()->noContent();
    }
}
