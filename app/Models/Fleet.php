<?php

namespace App\Models;

use App\Catalogs\MissionCatalog;
use App\Catalogs\WorldCatalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A named group of up to MAX_SHIPS ships that sails on missions together. */
#[Fillable(['name'])]
class Fleet extends Model
{
    public const MAX_PER_PLAYER = 10;

    public const MAX_SHIPS = 3;

    public function slots(): HasMany
    {
        return $this->hasMany(FleetSlot::class)->orderBy('position');
    }

    public function salvageDispatch(): HasOne
    {
        return $this->hasOne(SalvageDispatch::class);
    }

    /** Whether the fleet is away on salvage and cannot be changed or sent elsewhere. */
    public function isAway(): bool
    {
        return $this->salvageDispatch()->where('completes_at', '>', now())->exists();
    }

    /**
     * What a mission picker needs to know about the fleet: its ships, when any is repaired, and the salvage it is away on.
     * Load slots.ship and salvageDispatch first.
     *
     * @return array<string, mixed>
     */
    public function sailingSummary(MissionCatalog $missions, WorldCatalog $world): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'ships' => $this->slots->map(fn (FleetSlot $slot): array => [
                'id' => $slot->ship->id,
                'name' => $slot->ship->name,
                // Destroyed in battle: the ship cannot sail until this time.
                'repairCompletesAt' => $slot->ship->isUnderRepair() ? $slot->ship->repair_completes_at->toIso8601String() : null,
            ])->values()->all(),
            'salvage' => $this->salvageDispatch?->summary($missions, $world),
        ];
    }
}
