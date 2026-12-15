<?php

namespace App\Models;

use App\Data\ShipUpgrades;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

#[Fillable(['design_id', 'name', 'owned_weapon_id', 'completes_at', 'repair_started_at', 'repair_completes_at'])]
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

    public function isUnderRepair(): bool
    {
        return $this->repair_completes_at?->isFuture() ?? false;
    }

    /** Rejects use of a ship that is still under repair. */
    public function ensureNotUnderRepair(string $field): void
    {
        if ($this->isUnderRepair()) {
            throw ValidationException::withMessages([$field => "{$this->name} is under repair."]);
        }
    }

    /** Rejects sending a ship that is still under construction or repair on a battle or salvage. */
    public function ensureReadyToSail(string $field): void
    {
        $this->ensureBuilt($field);
        $this->ensureNotUnderRepair($field);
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
            'repair_started_at' => 'datetime',
            'repair_completes_at' => 'datetime',
        ];
    }
}
