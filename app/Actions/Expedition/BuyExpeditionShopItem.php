<?php

namespace App\Actions\Expedition;

use App\Enums\ExpeditionNodeState;
use App\Enums\ExpeditionNodeType;
use App\Models\Expedition;
use App\Models\ExpeditionNode;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class BuyExpeditionShopItem
{
    public function __construct(private ApplyExpeditionReward $applyReward) {}

    public function execute(Player $player, string $itemId, ?int $shipId, ?int $replaceShipId): Expedition
    {
        return DB::transaction(function () use ($player, $itemId, $shipId, $replaceShipId): Expedition {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);
            $node = self::openShop($expedition);

            $items = $node->offer['choices'];
            $index = collect($items)->search(fn (array $item) => $item['id'] === $itemId);

            if ($index === false) {
                throw ValidationException::withMessages(['itemId' => 'Unknown item.']);
            }

            $item = $items[$index];

            if ($item['sold']) {
                throw ValidationException::withMessages(['itemId' => 'That item has already been sold.']);
            }

            if ($expedition->currency < $item['price']) {
                throw ValidationException::withMessages(['itemId' => 'Not enough doubloons.']);
            }

            $this->applyReward->execute($expedition, $item, $shipId, $replaceShipId);
            $expedition->update(['currency' => $expedition->currency - $item['price']]);
            $items[$index]['sold'] = true;
            $node->update(['offer' => [...$node->offer, 'choices' => $items]]);

            return $expedition;
        }, 3);
    }

    public static function openShop(Expedition $expedition): ExpeditionNode
    {
        $node = $expedition->currentNode();

        if ($node === null || $node->type !== ExpeditionNodeType::Shop || $node->state !== ExpeditionNodeState::Active) {
            throw ValidationException::withMessages(['itemId' => 'There is no shop here.']);
        }

        return $node;
    }
}
