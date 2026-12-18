<?php

namespace App\Actions;

use App\Catalogs\WeaponCatalog;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Raises one of the player's weapons by a single enhancement level for gold. */
final readonly class EnhanceWeapon
{
    public function __construct(private WeaponCatalog $weapons) {}

    public function execute(Player $player, int $weaponId): void
    {
        DB::transaction(function () use ($player, $weaponId): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $weapon = $lockedPlayer->weapons()->findOrFail($weaponId);
            $holderId = $weapon->ship()->value('id');

            if ($weapon->stashed) {
                throw ValidationException::withMessages(['weapon' => 'Stashed weapons cannot be upgraded.']);
            }

            if ($holderId !== null) {
                $lockedPlayer->ensureShipCanChange($holderId, 'weapon');
            }
            $design = $this->weapons->find($weapon->design_id)
                ?? throw new LogicException('Unknown owned weapon design.');
            $cost = $design->enhancementCost($weapon->enhancement);

            if ($cost === null) {
                throw ValidationException::withMessages(['weapon' => "{$design->name} is already at the maximum enhancement."]);
            }

            if ($lockedPlayer->gold < $cost) {
                throw ValidationException::withMessages(['weapon' => "Not enough gold to upgrade the {$design->name}."]);
            }

            $lockedPlayer->decrement('gold', $cost);
            $weapon->increment('enhancement');
        }, 3);
    }
}
