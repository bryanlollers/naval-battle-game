<?php

namespace App\Models;

use App\Enums\ExpeditionNodeState;
use App\Enums\ExpeditionNodeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['act', 'key', 'layer', 'row', 'type', 'next_keys', 'state', 'contents', 'offer', 'currency_reward'])]
class ExpeditionNode extends Model
{
    public $timestamps = false;

    public function expedition(): BelongsTo
    {
        return $this->belongsTo(Expedition::class);
    }

    public function battle(): HasOne
    {
        return $this->hasOne(Battle::class);
    }

    protected function casts(): array
    {
        return [
            'act' => 'integer',
            'layer' => 'integer',
            'row' => 'integer',
            'type' => ExpeditionNodeType::class,
            'next_keys' => 'array',
            'state' => ExpeditionNodeState::class,
            'contents' => 'array',
            'offer' => 'array',
            'currency_reward' => 'integer',
        ];
    }
}
