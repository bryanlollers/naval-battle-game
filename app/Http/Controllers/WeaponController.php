<?php

namespace App\Http\Controllers;

use App\Actions\BuyWeapon;
use App\Actions\EnhanceWeapon;
use App\Actions\SellWeapon;
use App\Actions\StashWeapon;
use App\Actions\UnstashWeapon;
use App\Http\Presenters\GamePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WeaponController extends Controller
{
    public function __construct(private GamePresenter $presenter) {}

    public function store(Request $request, BuyWeapon $buy): JsonResponse
    {
        $data = $request->validate(['designId' => ['required', 'string', 'max:40']]);
        $player = $request->user()->player;
        $bought = $buy->execute($player, $data['designId']);

        return response()->json($this->presenter->inventory($player->refresh(), [$bought->id]), 201);
    }

    public function enhance(Request $request, int $weapon, EnhanceWeapon $enhance): JsonResponse
    {
        $player = $request->user()->player;
        $enhance->execute($player, $weapon);

        return response()->json($this->presenter->inventory($player->refresh(), [$weapon]));
    }

    public function stash(Request $request, int $weapon, StashWeapon $stash): JsonResponse
    {
        $player = $request->user()->player;
        $stash->execute($player, $weapon);

        return response()->json($this->presenter->inventory($player->refresh(), [$weapon]));
    }

    public function unstash(Request $request, int $weapon, UnstashWeapon $unstash): JsonResponse
    {
        $player = $request->user()->player;
        $unstash->execute($player, $weapon);

        return response()->json($this->presenter->inventory($player->refresh(), [$weapon]));
    }

    public function destroy(Request $request, int $weapon, SellWeapon $sell): JsonResponse
    {
        $player = $request->user()->player;
        $sell->execute($player, $weapon);

        return response()->json(['player' => $this->presenter->player($player->refresh())]);
    }
}
