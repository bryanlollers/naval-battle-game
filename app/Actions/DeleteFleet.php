<?php

namespace App\Actions;

use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Disbands a fleet. Its ships stay in the player's docks. */
final class DeleteFleet
{
    public function execute(Player $player, int $fleetId): void
    {
        DB::transaction(function () use ($player, $fleetId): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $fleet = $lockedPlayer->fleets()->findOrFail($fleetId);

            if ($fleet->isAway()) {
                throw ValidationException::withMessages(['fleet' => "{$fleet->name} is away on salvage."]);
            }

            if ($lockedPlayer->fleetInBattle($fleet->id)) {
                throw ValidationException::withMessages(['fleet' => "{$fleet->name} is in battle."]);
            }

            $fleet->delete();
        }, 3);
    }
}
