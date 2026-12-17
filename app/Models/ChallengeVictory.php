<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Faction Challenge captain the player has beaten, by CharacterCatalog id. Recorded on the first win only. */
#[Fillable(['captain_id', 'battle_id'])]
class ChallengeVictory extends Model
{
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
