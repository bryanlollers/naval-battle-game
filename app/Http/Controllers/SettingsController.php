<?php

namespace App\Http\Controllers;

use App\Actions\RenamePlayer;
use App\Models\Player;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['email' => $request->user()->email]);
    }

    public function renamePlayer(Request $request, RenamePlayer $rename): JsonResponse
    {
        $request->merge(['name' => Player::normalizeName($request->input('name'))]);
        $data = $request->validate(['name' => Player::NAME_RULES], Player::NAME_MESSAGES);
        $player = $request->user()->player;
        $rename->execute($player, $data['name']);

        return response()->json(['name' => $player->name]);
    }
}
