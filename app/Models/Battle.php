<?php

namespace App\Models;

use App\Combat\BattleOutcome;
use App\Combat\BattleState;
use App\Combat\Side;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One persisted battle. `state` holds the authoritative engine state; the child tables hold its snapshot and history. */
#[Fillable(['player_id', 'active_player_id', 'fleet_id', 'expedition_id', 'expedition_node_id', 'mission_id', 'rules_version', 'version', 'state', 'outcome', 'xp_reward', 'gold_reward', 'levels_gained', 'repair_cost', 'finished_at'])]
class Battle extends Model
{
    public function expedition(): BelongsTo
    {
        return $this->belongsTo(Expedition::class);
    }

    public function expeditionNode(): BelongsTo
    {
        return $this->belongsTo(ExpeditionNode::class);
    }

    public function combatants(): HasMany
    {
        return $this->hasMany(BattleCombatant::class)->orderBy('id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(BattleAction::class)->orderBy('sequence');
    }

    public function events(): HasMany
    {
        return $this->hasMany(BattleEvent::class)->orderBy('sequence');
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('active_player_id');
    }

    public function isActive(): bool
    {
        return $this->active_player_id !== null;
    }

    public function battleState(): BattleState
    {
        return BattleState::fromArray($this->state);
    }

    /** @return list<int> The level of every enemy ship, as snapshotted at battle start. */
    public function enemyLevels(): array
    {
        return $this->combatants()->where('side', Side::Enemy->value)->get()
            ->map(fn (BattleCombatant $combatant) => (int) $combatant->snapshot['level'])->values()->all();
    }

    protected function casts(): array
    {
        return [
            'active_player_id' => 'integer',
            'fleet_id' => 'integer',
            'expedition_id' => 'integer',
            'expedition_node_id' => 'integer',
            'rules_version' => 'integer',
            'version' => 'integer',
            'state' => 'array',
            'outcome' => BattleOutcome::class,
            'xp_reward' => 'integer',
            'gold_reward' => 'integer',
            'levels_gained' => 'integer',
            'repair_cost' => 'integer',
            'finished_at' => 'datetime',
        ];
    }
}
