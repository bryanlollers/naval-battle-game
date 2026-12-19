<?php

namespace App\Actions\Expedition;

use App\Catalogs\ExpeditionCatalog;
use App\Enums\ExpeditionNodeState;
use App\Enums\ExpeditionNodeType;
use App\Enums\ShipPart;
use App\Models\Expedition;
use App\Models\ExpeditionShip;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class UseRepairHarbor
{
    public function execute(Player $player, ?int $shipId, ?ShipPart $part): Expedition
    {
        return DB::transaction(function () use ($player, $shipId, $part): Expedition {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);
            $node = $expedition->currentNode();

            if ($node === null || $node->type !== ExpeditionNodeType::Repair || $node->state !== ExpeditionNodeState::Active) {
                throw ValidationException::withMessages(['shipId' => 'There is no harbor here.']);
            }

            if ($shipId === null) {
                if ($part !== null) {
                    throw ValidationException::withMessages(['shipId' => 'Choose a ship to upgrade.']);
                }
                $expedition->afloat()->each(fn (ExpeditionShip $ship) => $ship->repair(ExpeditionCatalog::FLEET_REPAIR_PERCENT));
                $expedition->completeNode($node);

                return $expedition;
            }

            $ship = $expedition->ships()->where('sunk', false)->findOrFail($shipId);

            if ($part === null) {
                $ship->repair(ExpeditionCatalog::REPAIR_PERCENT);
            } else {
                $ship->upgradePart($part);
            }

            $expedition->completeNode($node);

            return $expedition;
        }, 3);
    }
}
