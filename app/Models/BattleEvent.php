<?php

namespace App\Models;

use App\Combat\CombatEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One ordered combat event. */
#[Fillable(['battle_action_id', 'sequence', 'type', 'payload'])]
class BattleEvent extends Model
{
    public $timestamps = false;

    /** @return array{sequence: int, type: string, payload: array<string, mixed>} */
    public function toPresentation(): array
    {
        return ['sequence' => $this->sequence, 'type' => $this->type->value, 'payload' => $this->payload];
    }

    protected function casts(): array
    {
        return ['battle_action_id' => 'integer', 'sequence' => 'integer', 'type' => CombatEventType::class, 'payload' => 'array'];
    }
}
