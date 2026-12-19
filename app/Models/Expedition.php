<?php

namespace App\Models;

use App\Catalogs\ExpeditionCatalog;
use App\Data\MasteryAllocations;
use App\Enums\ExpeditionNodeState;
use App\Enums\ExpeditionStatus;
use App\Enums\ShipFaction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['player_id', 'active_player_id', 'seed', 'faction', 'level', 'upgrade_points', 'currency', 'act', 'current_node_key', 'learned_skills', 'equipped_skills', 'mastery_allocations', 'status', 'battles_won', 'finished_at'])]
class Expedition extends Model
{
    private const NUMERALS = ['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1];

    public static function lockActive(Player $lockedPlayer): self
    {
        return self::query()->where('active_player_id', $lockedPlayer->id)->lockForUpdate()->firstOrFail();
    }

    public function ensureNotInBattle(Player $lockedPlayer): void
    {
        if ($lockedPlayer->activeBattle()->exists()) {
            throw ValidationException::withMessages(['expedition' => 'Finish the current battle first.']);
        }
    }

    public function node(string $key): ExpeditionNode
    {
        return $this->nodes()->where('act', $this->act)->where('key', $key)->lockForUpdate()->firstOrFail();
    }

    public function afloat(): Collection
    {
        return $this->ships()->where('sunk', false)->reorder('position')->get();
    }

    public function uniqueShipName(string $name): string
    {
        $taken = $this->ships()->pluck('name')->all();
        $candidate = $name;
        for ($number = 2; in_array($candidate, $taken, true); $number++) {
            $candidate = "{$name} ".self::numeral($number);
        }

        return $candidate;
    }

    private static function numeral(int $number): string
    {
        $numeral = '';
        foreach (self::NUMERALS as $symbol => $value) {
            $numeral .= str_repeat($symbol, intdiv($number, $value));
            $number %= $value;
        }

        return $numeral;
    }

    public function completeNode(ExpeditionNode $node): void
    {
        $node->update(['state' => ExpeditionNodeState::Completed]);

        if (! $node->type->isBattle()) {
            $this->gainLevels(ExpeditionCatalog::LEVELS_PER_STOP);
        }

        if ($node->next_keys !== []) {
            $this->nodes()->where('act', $this->act)->whereIn('key', $node->next_keys)
                ->update(['state' => ExpeditionNodeState::Available->value]);
        }
    }

    public function gainLevels(int $levels): void
    {
        $this->update([
            'level' => min(app(ExpeditionCatalog::class)->maxLevel($this->act), $this->level + $levels),
            'upgrade_points' => $this->upgrade_points + $levels,
        ]);
    }

    public function mastery(): MasteryAllocations
    {
        return new MasteryAllocations($this->mastery_allocations ?? []);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(ExpeditionNode::class)->orderBy('act')->orderBy('layer')->orderBy('row');
    }

    public function ships(): HasMany
    {
        return $this->hasMany(ExpeditionShip::class)->orderBy('id')->chaperone();
    }

    public function weapons(): HasMany
    {
        return $this->hasMany(ExpeditionWeapon::class)->orderBy('id');
    }

    public function battles(): HasMany
    {
        return $this->hasMany(Battle::class)->orderBy('id');
    }

    public function isActive(): bool
    {
        return $this->status === ExpeditionStatus::Active;
    }

    public function currentNode(): ?ExpeditionNode
    {
        if ($this->current_node_key === null) {
            return null;
        }

        return $this->nodes()->where('act', $this->act)->where('key', $this->current_node_key)->first();
    }

    public function currentNodeResolved(): bool
    {
        $node = $this->currentNode();

        return $node === null || $node->state === ExpeditionNodeState::Completed;
    }

    public function end(ExpeditionStatus $status): void
    {
        $this->update(['status' => $status, 'active_player_id' => null, 'finished_at' => now()]);
    }

    protected function casts(): array
    {
        return [
            'active_player_id' => 'integer',
            'seed' => 'integer',
            'faction' => ShipFaction::class,
            'level' => 'integer',
            'upgrade_points' => 'integer',
            'currency' => 'integer',
            'act' => 'integer',
            'learned_skills' => 'array',
            'equipped_skills' => 'array',
            'mastery_allocations' => 'array',
            'status' => ExpeditionStatus::class,
            'battles_won' => 'integer',
            'finished_at' => 'datetime',
        ];
    }
}
