<?php

namespace App\Actions;

use App\Models\Player;
use Illuminate\Support\Facades\DB;

/** Pays out every salvage whose fleet has returned, freeing those fleets. Safe to call at any time. */
final class CollectSalvage
{
    public function execute(Player $player): void
    {
        if (! $player->salvageDispatches()->where('completes_at', '<=', now())->exists()) {
            return;
        }

        DB::transaction(function () use ($player): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $returned = $lockedPlayer->salvageDispatches()->where('completes_at', '<=', now())->get();

            if ($returned->isEmpty()) {
                return;
            }

            $lockedPlayer->increment('gold', $returned->sum('gold'));
            $lockedPlayer->salvageDispatches()->whereKey($returned->modelKeys())->delete();
        }, 3);

        $player->refresh();
    }
}
