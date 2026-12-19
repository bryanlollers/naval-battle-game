<?php

namespace App\Actions;

use App\Data\ShipTypeMastery;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AllocateMasteryPoints
{
    public function execute(Player $player, array $allocations): void
    {
        foreach ($allocations as $points) {
            foreach ($points as $value) {
                if ($value > ShipTypeMastery::MAX_POINTS_PER_STAT) {
                    throw ValidationException::withMessages(['allocations' => 'A stat can hold at most '.ShipTypeMastery::MAX_POINTS_PER_STAT.' mastery points per ship type.']);
                }
            }
        }

        $proposed = new ShipTypeMastery($allocations);

        DB::transaction(function () use ($player, $proposed): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $current = $lockedPlayer->mastery();

            foreach ($current->types as $type => $allocations) {
                foreach ($allocations->all() as $stat => $points) {
                    if ($proposed->types[$type]->points($stat) < $points) {
                        throw ValidationException::withMessages(['allocations' => 'Confirmed mastery points can only be removed with a reset.']);
                    }
                }
            }

            if ($proposed->total() > $lockedPlayer->masteryEarned()) {
                throw ValidationException::withMessages(['allocations' => 'You do not have enough mastery points.']);
            }

            $lockedPlayer->update(['mastery_allocations' => $proposed->toArray()]);
        }, 3);
    }
}
