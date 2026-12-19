<?php

namespace App\Models;

use App\Combat\Side;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A ship snapshotted at battle start (Combatant::toArray), with its current hull. */
#[Fillable(['combatant_key', 'side', 'position', 'owned_ship_id', 'expedition_ship_id', 'snapshot', 'hull'])]
class BattleCombatant extends Model
{
    public $timestamps = false;

    public function battle(): BelongsTo
    {
        return $this->belongsTo(Battle::class);
    }

    protected function casts(): array
    {
        return ['side' => Side::class, 'position' => 'integer', 'owned_ship_id' => 'integer', 'expedition_ship_id' => 'integer', 'snapshot' => 'array', 'hull' => 'integer'];
    }
}
