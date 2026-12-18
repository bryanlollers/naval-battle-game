<?php

namespace App\Actions;

use App\Catalogs\WeaponCatalog;
use App\Catalogs\WorldCatalog;
use App\Data\SeaDefinition;
use App\Data\WeaponDesign;
use App\Models\OwnedWeapon;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Buys a weapon design from the Foundry into the player's inventory, at +0. Price and rarity come from the catalog. */
final readonly class BuyWeapon
{
    public function __construct(private WeaponCatalog $weapons, private WorldCatalog $world) {}

    /** Whether the player's progression has opened the sea that unlocks this design's rarity. */
    public function isAvailable(Player $player, WeaponDesign $design): bool
    {
        return $player->hasOpenedSea($this->unlockSea($design));
    }

    private function unlockSeaName(WeaponDesign $design): string
    {
        return $this->unlockSea($design)->name;
    }

    public function execute(Player $player, string $designId): OwnedWeapon
    {
        $design = $this->weapons->find($designId)
            ?? throw ValidationException::withMessages(['designId' => 'Unknown weapon.']);

        return DB::transaction(function () use ($player, $design): OwnedWeapon {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);

            if (! $this->isAvailable($lockedPlayer, $design)) {
                throw ValidationException::withMessages(['designId' => "{$design->name} unlocks when {$this->unlockSeaName($design)} opens."]);
            }

            $price = $design->purchasePrice();

            if ($lockedPlayer->gold < $price) {
                throw ValidationException::withMessages(['designId' => "Not enough gold to buy {$design->name}."]);
            }

            $lockedPlayer->ensureInventoryHasRoom('designId', 'The inventory is full. Make room before buying another weapon.');

            $lockedPlayer->decrement('gold', $price);

            return $lockedPlayer->weapons()->create([
                'design_id' => $design->id,
                'enhancement' => 0,
            ]);
        }, 3);
    }

    private function unlockSea(WeaponDesign $design): SeaDefinition
    {
        return $this->world->findSea($design->rarity->unlockSeaId())
            ?? throw new LogicException('Unknown rarity unlock sea.');
    }
}
