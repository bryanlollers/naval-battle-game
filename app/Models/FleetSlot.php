<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['owned_ship_id', 'position'])]
class FleetSlot extends Model
{
    public $timestamps = false;

    public function ship(): BelongsTo
    {
        return $this->belongsTo(OwnedShip::class, 'owned_ship_id');
    }
}
