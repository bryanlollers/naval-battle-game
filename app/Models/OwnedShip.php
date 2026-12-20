<?php

namespace App\Models;

use App\Data\ShipUpgrades;
use App\Enums\ShipType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

#[Fillable(['design_id', 'name', 'owned_weapon_id', 'completes_on_day'])]
class OwnedShip extends Model
{
    public const SELL_PERCENT = 25;

    public function sellPrice(ShipType $type): int
    {
        return intdiv(($type->buildCost() + $this->upgrades()->invested($type)) * self::SELL_PERCENT, 100);
    }

    public function weapon(): BelongsTo
    {
        return $this->belongsTo(OwnedWeapon::class, 'owned_weapon_id');
    }

    public function isBuilt(int $currentDay): bool
    {
        return $currentDay >= $this->completes_on_day;
    }

    /** Rejects use of a ship that is still under construction. */
    public function ensureBuilt(int $currentDay, string $field): void
    {
        if (! $this->isBuilt($currentDay)) {
            throw ValidationException::withMessages([$field => "{$this->name} is still under construction."]);
        }
    }

    public function upgrades(): ShipUpgrades
    {
        return new ShipUpgrades($this->hull, $this->armor_plating, $this->rudder, $this->sails, $this->bulkheads);
    }

    protected function casts(): array
    {
        return [
            'hull' => 'integer',
            'armor_plating' => 'integer',
            'rudder' => 'integer',
            'sails' => 'integer',
            'bulkheads' => 'integer',
            'owned_weapon_id' => 'integer',
            'completes_on_day' => 'integer',
        ];
    }
}
