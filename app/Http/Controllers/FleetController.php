<?php

namespace App\Http\Controllers;

use App\Actions\CreateFleet;
use App\Actions\DeleteFleet;
use App\Actions\SaveFleet;
use App\Http\Presenters\GamePresenter;
use App\Models\Fleet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FleetController extends Controller
{
    public function __construct(private GamePresenter $presenter) {}

    public function store(Request $request, CreateFleet $create): JsonResponse
    {
        $player = $request->user()->player;
        $create->execute($player);

        return response()->json(['fleets' => $this->presenter->fleets($player)], 201);
    }

    public function update(Request $request, int $fleet, SaveFleet $save): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:24'],
            'shipIds' => ['present', 'array', 'list', 'max:'.Fleet::MAX_SHIPS],
            'shipIds.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $player = $request->user()->player;
        $save->execute($player, $fleet, $data['name'], array_map(intval(...), $data['shipIds']));

        return response()->json(['fleets' => $this->presenter->fleets($player)]);
    }

    public function destroy(Request $request, int $fleet, DeleteFleet $delete): JsonResponse
    {
        $player = $request->user()->player;
        $delete->execute($player, $fleet);

        return response()->json(['fleets' => $this->presenter->fleets($player)]);
    }
}
