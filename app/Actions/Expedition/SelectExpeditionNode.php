<?php

namespace App\Actions\Expedition;

use App\Enums\ExpeditionNodeState;
use App\Models\Expedition;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class SelectExpeditionNode
{
    public function __construct(private VisitExpeditionStop $visit) {}

    public function execute(Player $player, string $key): Expedition
    {
        return DB::transaction(function () use ($player, $key): Expedition {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);

            if (! $expedition->currentNodeResolved()) {
                throw ValidationException::withMessages(['key' => 'Resolve the current encounter first.']);
            }

            $node = $expedition->node($key);

            if ($node->state !== ExpeditionNodeState::Available) {
                throw ValidationException::withMessages(['key' => 'That destination cannot be reached.']);
            }

            $expedition->nodes()->where('act', $expedition->act)->where('state', ExpeditionNodeState::Available->value)
                ->whereKeyNot($node->id)->update(['state' => ExpeditionNodeState::Bypassed->value]);

            $node->update(['state' => ExpeditionNodeState::Active]);
            $expedition->update(['current_node_key' => $node->key]);
            $this->visit->execute($expedition, $node);

            return $expedition;
        }, 3);
    }
}
