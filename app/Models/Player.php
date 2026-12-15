<?php

namespace App\Models;

use App\Data\SeaDefinition;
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

    public function fleets(): HasMany
    {
        return $this->hasMany(Fleet::class)->orderBy('id');
    }

    public function skillResearch(): HasMany
    {
        return $this->hasMany(SkillResearch::class);
    }

    public function skillLoadouts(): HasMany
    {
        return $this->hasMany(SkillLoadout::class)->orderBy('position');
    }

    public function salvageDispatches(): HasMany
    {
        return $this->hasMany(SalvageDispatch::class);
    }

    /** Whether the player may sail this sea. Sea boss victories are not stored yet, so only the starting sea is open. */
    public function hasOpenedSea(SeaDefinition $sea): bool
    {
        return $sea->predecessorId === null;
    }

    protected function casts(): array
    {
        return ['faction' => ShipFaction::class, 'level' => 'integer', 'experience' => 'integer', 'gold' => 'integer', 'active_skill_loadout' => 'integer'];
    }
}
