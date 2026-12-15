<?php

namespace App\Actions;

use App\Catalogs\WeaponCatalog;
use App\Catalogs\WorldCatalog;
use App\Enums\WeaponRarity;
use App\Models\OwnedWeapon;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Buys a new weapon from the Foundry into the player's inventory, at +0. */
final readonly class BuyWeapon
{
    public function __construct(private WeaponCatalog $weapons, private WorldCatalog $world) {}

    /** Whether the player's progression has opened the sea that unlocks this rarity. */
    public function isRarityAvailable(Player $player, WeaponRarity $rarity): bool
    {
        $sea = $this->world->findSea($rarity->unlockSeaId())
            ?? throw new LogicException('Unknown rarity unlock sea.');

        return $player->level >= $sea->entryLevel;
    }

    public function execute(Player $player, string $designId, WeaponRarity $rarity): OwnedWeapon
    {
        $design = $this->weapons->find($designId)
            ?? throw ValidationException::withMessages(['designId' => 'Unknown weapon type.']);

        return DB::transaction(function () use ($player, $design, $rarity): OwnedWeapon {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);

            if (! $this->isRarityAvailable($lockedPlayer, $rarity)) {
                throw ValidationException::withMessages(['rarity' => ucfirst($rarity->value).' weapons are not available yet.']);
            }

            $price = $design->purchasePrice($rarity);

            if ($lockedPlayer->gold < $price) {
                throw ValidationException::withMessages(['designId' => "Not enough gold to buy a {$design->name}."]);
            }

            $lockedPlayer->decrement('gold', $price);

            return $lockedPlayer->weapons()->create([
                'design_id' => $design->id,
                'rarity' => $rarity,
                'enhancement' => 0,
            ]);
        }, 3);
    }
}
