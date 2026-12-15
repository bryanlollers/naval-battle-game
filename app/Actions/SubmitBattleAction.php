<?php

namespace App\Actions;

use App\Combat\CombatAction;
use App\Combat\CombatEngine;
use App\Combat\InvalidCombatAction;
use App\Models\Battle;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Resolves a player's action in their battle, then the enemy turns that follow, and persists everything atomically.
 * A repeated client action id returns the battle unchanged; a stale version is a conflict.
 */
final readonly class SubmitBattleAction
{
    public function __construct(
        private CombatEngine $engine,
        private RecordBattleProgress $record,
    ) {}

    /** @param  int  $version  The battle version the client acted on. */
    public function execute(Player $player, int $battleId, int $version, string $clientActionId, CombatAction $action): Battle
    {
        return DB::transaction(function () use ($player, $battleId, $version, $clientActionId, $action): Battle {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $battle = $lockedPlayer->battles()->lockForUpdate()->findOrFail($battleId);

            if ($battle->actions()->where('client_action_id', $clientActionId)->exists()) {
                return $battle;
            }

            if (! $battle->isActive()) {
                throw new ConflictHttpException('The battle is over.');
            }

            if ($battle->version !== $version) {
                throw new ConflictHttpException('The battle has moved on; reload it.');
            }

            $state = $battle->battleState();

            try {
                $resolved = $this->engine->submit($state, $action);
            } catch (InvalidCombatAction $exception) {
                throw ValidationException::withMessages(['action' => $exception->getMessage()]);
            }

            $this->record->execute($battle, $state, [], $resolved, $clientActionId);

            return $battle->refresh();
        }, 3);
    }
}
