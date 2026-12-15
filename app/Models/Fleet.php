<?php

namespace App\Models;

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
}
