<?php

namespace App\Models;

use App\Enums\ShipFaction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'name_key', 'faction', 'level', 'gold'])]
class Player extends Model
{
    public function ships(): HasMany
    {
        return $this->hasMany(OwnedShip::class);
    }

    public function weapons(): HasMany
    {
        return $this->hasMany(OwnedWeapon::class);
    }

    public function fleetSlots(): HasMany
    {
        return $this->hasMany(FleetSlot::class)->orderBy('position');
    }

    protected function casts(): array
    {
        return ['faction' => ShipFaction::class, 'level' => 'integer', 'gold' => 'integer'];
    }
}
