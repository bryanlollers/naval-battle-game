<?php

namespace App\Http\Controllers;

use App\Actions\BuildShip;
use App\Actions\EquipWeapon;
use App\Actions\SellShip;
use App\Actions\UpgradeShipPart;
use App\Enums\ShipPart;
use App\Enums\ShipType;
use App\Http\Presenters\GamePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ShipController extends Controller
{
    public function __construct(private GamePresenter $presenter) {}

    public function store(Request $request, BuildShip $build): JsonResponse
    {
        $data = $request->validate(['type' => ['required', 'string', Rule::enum(ShipType::class)]]);
        $player = $request->user()->player;
        $built = $build->execute($player, ShipType::from($data['type']));

        return response()->json($this->presenter->inventory($player->refresh(), [$built->owned_weapon_id]), 201);
    }

    public function rename(Request $request, int $ship): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40']]);
        $ownedShip = $request->user()->player->ships()->findOrFail($ship);
        $ownedShip->update(['name' => $data['name']]);

        return response()->json(['name' => $ownedShip->name]);
    }

    public function destroy(Request $request, int $ship, SellShip $sell): JsonResponse
    {
        $player = $request->user()->player;
        $weaponId = $sell->execute($player, $ship);

        return response()->json([...$this->presenter->inventory($player->refresh(), [$weaponId]), 'fleets' => $this->presenter->fleets($player)]);
    }

    public function upgrade(Request $request, int $ship, UpgradeShipPart $upgrade): JsonResponse
    {
        $data = $request->validate(['part' => ['required', 'string', Rule::enum(ShipPart::class)]]);
        $player = $request->user()->player;
        $upgrade->execute($player, $ship, ShipPart::from($data['part']));

        return response()->json($this->presenter->inventory($player->refresh(), [$player->ships()->whereKey($ship)->value('owned_weapon_id')]));
    }

    public function equipWeapon(Request $request, int $ship, EquipWeapon $equip): JsonResponse
    {
        $data = $request->validate(['weaponId' => ['required', 'integer', 'min:1']]);
        $player = $request->user()->player;
        $replaced = $player->ships()->whereKey($ship)->value('owned_weapon_id');
        $equip->execute($player, $ship, (int) $data['weaponId']);

        return response()->json($this->presenter->inventory($player, [(int) $data['weaponId'], $replaced]));
    }
}
