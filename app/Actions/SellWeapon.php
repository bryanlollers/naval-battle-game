<?php

namespace App\Actions;

use App\Catalogs\WeaponCatalog;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final readonly class SellWeapon
{
    public function __construct(private WeaponCatalog $weapons) {}

    public function execute(Player $player, int $weaponId): void
    {
        DB::transaction(function () use ($player, $weaponId): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $weapon = $lockedPlayer->weapons()->findOrFail($weaponId);

            if (! $weapon->stashed) {
                throw ValidationException::withMessages(['weaponId' => 'Only stashed weapons can be sold.']);
            }

            $design = $this->weapons->find($weapon->design_id)
                ?? throw new LogicException('Unknown owned weapon design.');

            $lockedPlayer->increment('gold', $design->sellPrice($weapon->enhancement));
            $weapon->delete();
        }, 3);
    }
}
