<?php

namespace App\Actions;

use App\Catalogs\ShipCatalog;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final readonly class SellShip
{
    public function __construct(private ShipCatalog $ships) {}

    public function execute(Player $player, int $shipId): int
    {
        return DB::transaction(function () use ($player, $shipId): int {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $ship = $lockedPlayer->ships()->findOrFail($shipId);
            $lockedPlayer->ensureShipCanChange($ship->id, 'ship');

            $otherBuiltShips = $lockedPlayer->ships()->whereKeyNot($ship->id)->where('completes_on_day', '<=', $lockedPlayer->current_day)->count();

            if ($otherBuiltShips === 0) {
                throw ValidationException::withMessages(['ship' => 'You must keep at least one completed combat ship.']);
            }

            $design = $this->ships->find($ship->design_id) ?? throw new LogicException('Unknown owned ship design.');
            $weaponId = $ship->owned_weapon_id;

            $lockedPlayer->increment('gold', $ship->sellPrice($design->type));
            $ship->delete();

            return $weaponId;
        }, 3);
    }
}
