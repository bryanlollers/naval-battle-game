<?php

namespace App\Actions;

use App\Catalogs\ShipCatalog;
use App\Enums\ShipType;
use App\Models\OwnedShip;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Orders a new ship of the player's faction for its type's gold cost. It is under construction for its type's build days.
 * Ships of different types can be built at once, but only one of each type at a time. Every ship is armed, so it is launched with a common Standard Cannon.
 */
final readonly class BuildShip
{
    public const STARTER_WEAPON = 'standard-cannon';

    public function __construct(private ShipCatalog $ships) {}

    public function execute(Player $player, ShipType $type): OwnedShip
    {
        return DB::transaction(function () use ($player, $type): OwnedShip {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $design = $this->ships->find($lockedPlayer->faction->value.'-'.$type->value)
                ?? throw new LogicException('Unknown ship design.');

            if ($lockedPlayer->ships()->where('design_id', $design->id)->where('completes_on_day', '>', $lockedPlayer->current_day)->exists()) {
                throw ValidationException::withMessages(['type' => 'A '.$type->label().' is already under construction.']);
            }

            if ($lockedPlayer->gold < $type->buildCost()) {
                throw ValidationException::withMessages(['type' => 'Not enough gold to build a '.$type->label().'.']);
            }

            $lockedPlayer->ensureInventoryHasRoom('type', "The inventory is full. Make room for the new ship's weapon before building.");

            $lockedPlayer->decrement('gold', $type->buildCost());

            $weapon = $lockedPlayer->weapons()->create([
                'design_id' => self::STARTER_WEAPON,
                'enhancement' => 0,
            ]);

            return $lockedPlayer->ships()->create([
                'design_id' => $design->id,
                'name' => $design->name,
                'owned_weapon_id' => $weapon->id,
                'completes_on_day' => $lockedPlayer->current_day + $type->buildDays(),
            ]);
        }, 3);
    }
}
