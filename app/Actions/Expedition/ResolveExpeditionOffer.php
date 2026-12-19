<?php

namespace App\Actions\Expedition;

use App\Catalogs\ExpeditionCatalog;
use App\Enums\ExpeditionNodeType;
use App\Models\Expedition;
use App\Models\ExpeditionShip;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ResolveExpeditionOffer
{
    public function __construct(
        private ApplyExpeditionReward $applyReward,
        private BeginExpeditionAct $beginAct,
    ) {}

    public function execute(Player $player, ?string $choiceId, ?int $shipId, ?int $replaceShipId): Expedition
    {
        return DB::transaction(function () use ($player, $choiceId, $shipId, $replaceShipId): Expedition {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);
            $node = $expedition->currentNode();

            if ($node === null || $node->type === ExpeditionNodeType::Shop || $node->offer === null || $node->offer['resolved']) {
                throw ValidationException::withMessages(['choiceId' => 'There is no reward to claim.']);
            }

            if ($choiceId !== null) {
                $choice = collect($node->offer['choices'])->firstWhere('id', $choiceId)
                    ?? throw ValidationException::withMessages(['choiceId' => 'Unknown reward.']);
                $this->applyReward->execute($expedition, $choice, $shipId, $replaceShipId);
            }

            $node->update(['offer' => [...$node->offer, 'resolved' => true, 'choiceId' => $choiceId]]);
            $expedition->completeNode($node);

            if ($node->type === ExpeditionNodeType::Boss) {
                $expedition->afloat()->each(fn (ExpeditionShip $ship) => $ship->repair(ExpeditionCatalog::ACT_CLEAR_REPAIR_PERCENT));
                $this->beginAct->execute($expedition, $expedition->act + 1);
                $expedition->gainLevels(ExpeditionCatalog::ACT_CLEAR_LEVELS);
            }

            return $expedition;
        }, 3);
    }
}
