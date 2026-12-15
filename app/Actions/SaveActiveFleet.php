<?php

namespace App\Actions;

use App\Models\Player;
use Illuminate\Support\Facades\DB;

final class SaveActiveFleet
{
    /** @param list<int> $shipIds */
    public function execute(Player $player, array $shipIds): void
    {
        DB::transaction(function () use ($player, $shipIds): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $ships = $lockedPlayer->ships()->whereKey($shipIds)->get();
            abort_unless($ships->count() === count($shipIds), 404);
            $ships->each->ensureBuilt('shipIds');

            $lockedPlayer->fleetSlots()->delete();

            foreach ($shipIds as $index => $shipId) {
                $lockedPlayer->fleetSlots()->create(['owned_ship_id' => $shipId, 'position' => $index + 1]);
            }
        }, 3);
    }
}
