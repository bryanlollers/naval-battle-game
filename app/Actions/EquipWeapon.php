<?php

namespace App\Actions;

use App\Models\OwnedShip;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Equips one of the player's weapons on one of their ships. Ships are always armed, so the ship's current
 * weapon is never simply removed: if the chosen weapon is on another ship, the two ships swap weapons;
 * otherwise the replaced weapon returns to the player's inventory.
 */
final class EquipWeapon
{
    public function execute(Player $player, int $shipId, int $weaponId): void
    {
        DB::transaction(function () use ($player, $shipId, $weaponId): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $ship = $lockedPlayer->ships()->findOrFail($shipId);
            $weapon = $lockedPlayer->weapons()->findOrFail($weaponId);
            if ($weapon->stashed) {
                throw ValidationException::withMessages(['weaponId' => 'Stashed weapons cannot be equipped.']);
            }

            $ship->ensureBuilt($lockedPlayer->current_day, 'weaponId');
            $lockedPlayer->ensureShipCanChange($ship->id, 'weaponId');

            if ($ship->owned_weapon_id === $weapon->id) {
                return;
            }

            $holder = $lockedPlayer->ships()->where('owned_weapon_id', $weapon->id)->first();

            if ($holder instanceof OwnedShip) {
                $holder->ensureBuilt($lockedPlayer->current_day, 'weaponId');
                $lockedPlayer->ensureShipCanChange($holder->id, 'weaponId');
                // Clear first: owned_weapon_id is unique, so the swap goes through null.
                $replaced = $ship->owned_weapon_id;
                $ship->update(['owned_weapon_id' => null]);
                $holder->update(['owned_weapon_id' => $replaced]);
            }

            $ship->update(['owned_weapon_id' => $weapon->id]);
        }, 3);
    }
}
