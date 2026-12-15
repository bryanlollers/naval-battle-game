<?php

namespace App\Actions;

use App\Catalogs\ShipCatalog;
use App\Data\ShipUpgrades;
use App\Enums\ShipPart;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Raises one part of one of the player's ships by a single level for gold. */
final readonly class UpgradeShipPart
{
    public function __construct(private ShipCatalog $ships) {}

    public function execute(Player $player, int $shipId, ShipPart $part): void
    {
        DB::transaction(function () use ($player, $shipId, $part): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $ship = $lockedPlayer->ships()->findOrFail($shipId);
            $ship->ensureBuilt('part');
            $ship->ensureNotUnderRepair('part');
            $lockedPlayer->ensureShipCanChange($ship->id, 'part');

            $design = $this->ships->find($ship->design_id) ?? throw new LogicException('Unknown owned ship design.');
            $cost = ShipUpgrades::cost($design->type, $ship->upgrades()->level($part));

            if ($cost === null) {
                throw ValidationException::withMessages(['part' => "{$part->label()} is already at the maximum level."]);
            }

            if ($lockedPlayer->gold < $cost) {
                throw ValidationException::withMessages(['part' => "Not enough gold to upgrade the {$part->label()}."]);
            }

            $lockedPlayer->decrement('gold', $cost);
            $ship->increment($part->column());
        }, 3);
    }
}
