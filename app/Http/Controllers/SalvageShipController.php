<?php

namespace App\Http\Controllers;

use App\Actions\BuildSalvageShip;
use App\Actions\SellSalvageShip;
use App\Enums\SalvageShipSize;
use App\Http\Presenters\GamePresenter;
use App\Models\Player;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SalvageShipController extends Controller
{
    public function __construct(private GamePresenter $presenter) {}

    public function store(Request $request, BuildSalvageShip $build): JsonResponse
    {
        $data = $request->validate(['size' => ['required', 'string', Rule::enum(SalvageShipSize::class)]]);
        $player = $request->user()->player;
        $build->execute($player, SalvageShipSize::from($data['size']));

        return response()->json($this->salvageState($player->refresh()), 201);
    }

    public function destroy(Request $request, int $ship, SellSalvageShip $sell): JsonResponse
    {
        $player = $request->user()->player;
        $sell->execute($player, $ship);

        return response()->json($this->salvageState($player->refresh()));
    }

    private function salvageState(Player $player): array
    {
        return ['player' => $this->presenter->player($player), 'salvageShips' => $this->presenter->salvageShips($player)];
    }
}
