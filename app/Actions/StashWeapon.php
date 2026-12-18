<?php

namespace App\Actions;

use App\Models\OwnedWeapon;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StashWeapon
{
    public function execute(Player $player, int $weaponId): void
    {
        DB::transaction(function () use ($player, $weaponId): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $weapon = $lockedPlayer->weapons()->findOrFail($weaponId);

            if ($weapon->stashed) {
                throw ValidationException::withMessages(['weaponId' => 'This weapon is already in the stash.']);
            }

            if ($lockedPlayer->ships()->where('owned_weapon_id', $weapon->id)->exists()) {
                throw ValidationException::withMessages(['weaponId' => 'Equipped weapons cannot be stashed.']);
            }

            if ($lockedPlayer->weapons()->where('stashed', true)->count() >= OwnedWeapon::STASH_CAPACITY) {
                throw ValidationException::withMessages(['weaponId' => 'The stash is full.']);
            }

            $weapon->update(['stashed' => true]);
        }, 3);
    }
}
