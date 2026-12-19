<?php

namespace App\Actions\Expedition;

use App\Enums\ExpeditionStatus;
use App\Models\Expedition;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class AbandonExpedition
{
    public function execute(Player $player): void
    {
        DB::transaction(function () use ($player): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);

            if ($expedition->battles()->whereNotNull('active_player_id')->exists()) {
                throw ValidationException::withMessages(['expedition' => 'Finish the current battle first.']);
            }

            $expedition->end(ExpeditionStatus::Abandoned);
        }, 3);
    }
}
