<?php

namespace App\Actions\Expedition;

use App\Models\Expedition;
use App\Models\Player;
use Illuminate\Support\Facades\DB;

final readonly class DiscardExpeditionWeapon
{
    public function execute(Player $player, int $weaponId): Expedition
    {
        return DB::transaction(function () use ($player, $weaponId): Expedition {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);
            $expedition->weapons()->findOrFail($weaponId)->delete();

            return $expedition;
        }, 3);
    }
}
