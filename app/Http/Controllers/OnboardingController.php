<?php

namespace App\Http\Controllers;

use App\Actions\CompleteOnboarding;
use App\Enums\ShipFaction;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class OnboardingController extends Controller
{
    public function store(Request $request, CompleteOnboarding $onboarding): Response
    {
        $name = $request->input('name');

        if (is_string($name)) {
            $request->merge(['name' => preg_replace('/ +/', ' ', trim($name))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:24', 'regex:/\A[A-Za-z0-9][A-Za-z0-9 _-]*[A-Za-z0-9]\z/'],
            'faction' => ['required', Rule::in([ShipFaction::Naval->value, ShipFaction::Pirate->value])],
            'confirmed' => ['accepted'],
        ], [
            'name.regex' => 'Use letters, digits, spaces, hyphens, or underscores, and start and end with a letter or digit.',
            'confirmed.accepted' => 'Confirm your player name and faction to continue.',
        ]);

        $onboarding->execute($request->user(), $data['name'], ShipFaction::from($data['faction']));

        return response()->noContent();
    }
}
