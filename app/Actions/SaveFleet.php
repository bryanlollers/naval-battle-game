<?php

namespace App\Actions;

use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Renames a fleet and sets its ships in order. A ship can sail in only one fleet. */
final class SaveFleet
{
    /** @param list<int> $shipIds */
    public function execute(Player $player, int $fleetId, string $name, array $shipIds): void
    {
        DB::transaction(function () use ($player, $fleetId, $name, $shipIds): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $fleet = $lockedPlayer->fleets()->findOrFail($fleetId);
            $ships = $lockedPlayer->ships()->whereKey($shipIds)->get();
            abort_unless($ships->count() === count($shipIds), 404);
            $ships->each->ensureBuilt('shipIds');

            if ($fleet->isAway()) {
                throw ValidationException::withMessages(['shipIds' => "{$fleet->name} is away on salvage."]);
            }

            if ($lockedPlayer->fleetInBattle($fleet->id)) {
                throw ValidationException::withMessages(['shipIds' => "{$fleet->name} is in battle."]);
            }

            $taken = $lockedPlayer->fleets()->whereKeyNot($fleet->id)
                ->whereHas('slots', fn ($slots) => $slots->whereIn('owned_ship_id', $shipIds))->value('name');

            if ($taken !== null) {
                throw ValidationException::withMessages(['shipIds' => "A ship is already sailing in {$taken}."]);
            }

            $fleet->update(['name' => $name]);
            $fleet->slots()->delete();

            foreach ($shipIds as $index => $shipId) {
                $fleet->slots()->create(['owned_ship_id' => $shipId, 'position' => $index + 1]);
            }
        }, 3);
    }
}
