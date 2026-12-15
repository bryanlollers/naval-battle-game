<?php

namespace App\Actions;

use App\Models\Fleet;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds an empty fleet, named "Fleet N" after the lowest free number, up to Fleet::MAX_PER_PLAYER. */
final class CreateFleet
{
    public function execute(Player $player): Fleet
    {
        return DB::transaction(function () use ($player): Fleet {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $names = $lockedPlayer->fleets()->pluck('name')->all();

            if (count($names) >= Fleet::MAX_PER_PLAYER) {
                throw ValidationException::withMessages(['fleet' => 'You can have at most '.Fleet::MAX_PER_PLAYER.' fleets.']);
            }

            $number = 1;
            while (in_array("Fleet {$number}", $names, true)) {
                $number++;
            }

            return $lockedPlayer->fleets()->create(['name' => "Fleet {$number}"]);
        }, 3);
    }
}
