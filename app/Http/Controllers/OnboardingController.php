<?php

namespace App\Http\Controllers;

use App\Actions\CompleteOnboarding;
use App\Enums\ShipFaction;
use App\Models\Player;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class OnboardingController extends Controller
{
    public function store(Request $request, CompleteOnboarding $onboarding): Response
    {
        $request->merge(['name' => Player::normalizeName($request->input('name'))]);
        $data = $request->validate([
            'name' => Player::NAME_RULES,
            'faction' => ['required', Rule::in([ShipFaction::Naval->value, ShipFaction::Pirate->value])],
            'confirmed' => ['accepted'],
        ], [
            ...Player::NAME_MESSAGES,
            'confirmed.accepted' => 'Confirm your player name and faction to continue.',
        ]);

        $onboarding->execute($request->user(), $data['name'], ShipFaction::from($data['faction']));

        return response()->noContent();
    }
}
