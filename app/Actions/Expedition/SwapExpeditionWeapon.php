<?php

namespace App\Actions\Expedition;

use App\Models\Expedition;
use App\Models\Player;
use Illuminate\Support\Facades\DB;

final readonly class SwapExpeditionWeapon
{
    public function execute(Player $player, int $shipId, int $weaponId): Expedition
    {
        return DB::transaction(function () use ($player, $shipId, $weaponId): Expedition {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);
            $expedition->ensureNotInBattle($lockedPlayer);

            $ship = $expedition->ships()->where('sunk', false)->findOrFail($shipId);
            $weapon = $expedition->weapons()->findOrFail($weaponId);

            [$designId, $enhancement] = [$ship->weapon_design_id, $ship->weapon_enhancement];
            $ship->update(['weapon_design_id' => $weapon->design_id, 'weapon_enhancement' => $weapon->enhancement]);
            $weapon->update(['design_id' => $designId, 'enhancement' => $enhancement]);

            return $expedition;
        }, 3);
    }
}
