<?php

namespace App\Actions;

use App\Enums\ShipType;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ResetMasteryPoints
{
    public function execute(Player $player, ?ShipType $type): void
    {
        DB::transaction(function () use ($player, $type): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $mastery = $lockedPlayer->mastery();
            $cost = $mastery->resetCost($type);

            if ($cost === 0) {
                throw ValidationException::withMessages(['mastery' => 'No mastery points are allocated.']);
            }

            if ($lockedPlayer->gold < $cost) {
                throw ValidationException::withMessages(['mastery' => 'Not enough gold to reset mastery points.']);
            }

            $lockedPlayer->update([
                'gold' => $lockedPlayer->gold - $cost,
                'mastery_allocations' => $mastery->without($type)->toArray(),
            ]);
        }, 3);
    }
}
