<?php

namespace App\Actions;

use App\Models\Player;

final class AdvanceDay
{
    public function execute(Player $lockedPlayer): void
    {
        $lockedPlayer->current_day++;
        $returned = $lockedPlayer->salvageDispatches()->where('completes_on_day', '<=', $lockedPlayer->current_day)->get();
        $lockedPlayer->gold += (int) $returned->sum('gold');
        $lockedPlayer->save();

        if ($returned->isNotEmpty()) {
            $lockedPlayer->salvageDispatches()->whereKey($returned->modelKeys())->delete();
        }
    }
}
