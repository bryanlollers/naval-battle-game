<?php

namespace App\Models;

use App\Combat\ActionType;
use App\Combat\Side;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One accepted player or enemy action. */
#[Fillable(['sequence', 'side', 'combatant_key', 'type', 'payload', 'client_action_id', 'created_at'])]
class BattleAction extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'side' => Side::class, 'type' => ActionType::class, 'payload' => 'array'];
    }
}
