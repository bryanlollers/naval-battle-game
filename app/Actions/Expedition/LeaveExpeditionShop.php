<?php

namespace App\Actions\Expedition;

use App\Models\Expedition;
use App\Models\Player;
use Illuminate\Support\Facades\DB;

final readonly class LeaveExpeditionShop
{
    public function execute(Player $player): Expedition
    {
        return DB::transaction(function () use ($player): Expedition {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);
            $node = BuyExpeditionShopItem::openShop($expedition);

            $node->update(['offer' => [...$node->offer, 'resolved' => true]]);
            $expedition->completeNode($node);

            return $expedition;
        }, 3);
    }
}
