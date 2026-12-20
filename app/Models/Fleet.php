<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /**
     * What a mission picker needs to know about the fleet: its ships. Load slots.ship first.
     *
     * @return array<string, mixed>
     */
    public function sailingSummary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'ships' => $this->slots->map(fn (FleetSlot $slot): array => [
                'id' => $slot->ship->id,
                'name' => $slot->ship->name,
            ])->values()->all(),
        ];
    }
}
