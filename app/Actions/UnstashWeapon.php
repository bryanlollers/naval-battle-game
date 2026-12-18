<?php

namespace App\Actions;

use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UnstashWeapon
{
    public function execute(Player $player, int $weaponId): void
    {
        DB::transaction(function () use ($player, $weaponId): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $weapon = $lockedPlayer->weapons()->findOrFail($weaponId);

            if (! $weapon->stashed) {
                throw ValidationException::withMessages(['weaponId' => 'This weapon is not in the stash.']);
            }

            $lockedPlayer->ensureInventoryHasRoom('weaponId', 'The inventory is full.');
            $weapon->update(['stashed' => false]);
        }, 3);
    }
}
