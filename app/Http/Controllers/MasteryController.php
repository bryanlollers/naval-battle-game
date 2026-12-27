<?php

namespace App\Http\Controllers;

use App\Actions\AllocateMasteryPoints;
use App\Actions\ResetMasteryPoints;
use App\Data\MasteryAllocations;
use App\Data\ShipTypeMastery;
use App\Enums\ShipType;
use App\Http\Presenters\GamePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MasteryController extends Controller
{
    public function __construct(private GamePresenter $presenter) {}

    public function update(Request $request, AllocateMasteryPoints $allocate): JsonResponse
    {
        $stats = array_keys(MasteryAllocations::BONUS_PER_POINT);
        $types = array_map(fn (ShipType $type) => $type->value, ShipType::cases());
        $rules = ['allocations' => ['required', 'array:'.implode(',', $types)]];

        foreach ($types as $type) {
            $rules["allocations.{$type}"] = ['required', 'array:'.implode(',', $stats)];

            foreach ($stats as $stat) {
                $rules["allocations.{$type}.{$stat}"] = ['required', 'integer', 'min:0', 'max:'.ShipTypeMastery::MAX_POINTS_PER_STAT];
            }
        }

        $data = $request->validate($rules);
        $player = $request->user()->player;
        $allocate->execute($player, array_map(fn (array $points) => array_map(intval(...), $points), $data['allocations']));

        return response()->json($this->presenter->masteryUpdate($player->refresh()));
    }

    public function reset(Request $request, ResetMasteryPoints $reset): JsonResponse
    {
        $data = $request->validate(['shipType' => ['required', 'string', 'in:all,'.implode(',', array_map(fn (ShipType $type) => $type->value, ShipType::cases()))]]);
        $player = $request->user()->player;
        $reset->execute($player, ShipType::tryFrom($data['shipType']));

        return response()->json($this->presenter->masteryUpdate($player->refresh()));
    }
}
