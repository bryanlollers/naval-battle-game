<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A boss the player has defeated, by BossCatalog id. Permanent: it keeps the next sea open. */
#[Fillable(['boss_id', 'battle_id'])]
class BossVictory extends Model
{
    public const UPDATED_AT = null;

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function battle(): BelongsTo
    {
        return $this->belongsTo(Battle::class);
    }

    protected function casts(): array
    {
        return ['player_id' => 'integer', 'battle_id' => 'integer'];
    }
}
