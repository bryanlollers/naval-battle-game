<?php

namespace App\Models;

use App\Data\ShipUpgrades;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

#[Fillable(['design_id', 'name', 'owned_weapon_id', 'completes_at'])]
class OwnedShip extends Model
{
    public function weapon(): BelongsTo
    {
        return $this->belongsTo(OwnedWeapon::class, 'owned_weapon_id');
    }

    public function isBuilt(): bool
    {
        return ! $this->completes_at->isFuture();
    }

    /** Rejects use of a ship that is still under construction. */
    public function ensureBuilt(string $field): void
    {
        if (! $this->isBuilt()) {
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
            'completes_at' => 'datetime',
        ];
    }
}
