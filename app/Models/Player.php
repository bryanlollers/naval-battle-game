<?php

namespace App\Models;

use App\Enums\ShipFaction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'name_key', 'faction', 'level', 'experience', 'gold', 'active_skill_loadout'])]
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

    public function skillResearch(): HasMany
    {
        return $this->hasMany(SkillResearch::class);
    }

    public function skillLoadouts(): HasMany
    {
        return $this->hasMany(SkillLoadout::class)->orderBy('position');
    }

    protected function casts(): array
    {
        return ['faction' => ShipFaction::class, 'level' => 'integer', 'experience' => 'integer', 'gold' => 'integer', 'active_skill_loadout' => 'integer'];
    }
}
