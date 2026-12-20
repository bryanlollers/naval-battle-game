<?php

namespace App\Actions;

use App\Enums\SalvageShipSize;
use App\Models\Player;
use App\Models\SalvageShip;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BuildSalvageShip
{
    public function execute(Player $player, SalvageShipSize $size): SalvageShip
    {
        return DB::transaction(function () use ($player, $size): SalvageShip {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);

            if ($lockedPlayer->salvageShips()->count() >= SalvageShip::MAX_PER_PLAYER) {
                throw ValidationException::withMessages(['size' => 'You can own at most '.SalvageShip::MAX_PER_PLAYER.' salvage ships.']);
            }

            if ($lockedPlayer->gold < $size->buildCost()) {
                throw ValidationException::withMessages(['size' => "Not enough gold to build a {$size->shipName()}."]);
            }

            $lockedPlayer->decrement('gold', $size->buildCost());

            return $lockedPlayer->salvageShips()->create([
                'size' => $size,
                'completes_on_day' => $lockedPlayer->current_day + $size->buildDays(),
            ]);
        }, 3);
    }
}
