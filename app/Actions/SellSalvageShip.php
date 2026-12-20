<?php

namespace App\Actions;

use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SellSalvageShip
{
    public function execute(Player $player, int $shipId): void
    {
        DB::transaction(function () use ($player, $shipId): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $ship = $lockedPlayer->salvageShips()->findOrFail($shipId);

            if ($ship->dispatch()->exists()) {
                throw ValidationException::withMessages(['ship' => "{$ship->size->shipName()} cannot be sold while on a salvage mission."]);
            }

            $lockedPlayer->increment('gold', $ship->sellPrice());
            $ship->delete();
        }, 3);
    }
}
