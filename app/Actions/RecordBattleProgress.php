<?php

namespace App\Actions;

use App\Combat\BattleState;
use App\Combat\CombatEvent;
use App\Combat\ResolvedAction;
use App\Models\Battle;
use App\Models\BattleAction;

/**
 * Persists engine progress: the accepted actions and their ordered events, the new state and hull values, and a bumped
 * version; then finalizes the battle if it ended. Callers run it inside the transaction that locked the battle.
 */
final readonly class RecordBattleProgress
{
    public function __construct(private FinalizeBattle $finalize) {}

    /**
     * @param  list<CombatEvent>  $leadingEvents  Events that belong to no action (battle start).
     * @param  list<ResolvedAction>  $resolved
     * @param  ?string  $clientActionId  Idempotency key of the player's submission, stored on its action.
     */
    public function execute(Battle $battle, BattleState $state, array $leadingEvents, array $resolved, ?string $clientActionId = null): void
    {
        $actionSequence = (int) $battle->actions()->max('sequence');
        $eventSequence = (int) $battle->events()->max('sequence');

        $this->recordEvents($battle, null, $leadingEvents, $eventSequence);

        foreach ($resolved as $index => $entry) {
            $action = $battle->actions()->create([
                'sequence' => ++$actionSequence,
                'side' => $entry->side,
                'combatant_key' => $entry->combatantId,
                'type' => $entry->action->type,
                'payload' => ['targets' => $entry->action->targets, 'skillId' => $entry->action->skillId],
                'client_action_id' => $index === 0 ? $clientActionId : null,
                'created_at' => now(),
            ]);
            $this->recordEvents($battle, $action, $entry->events, $eventSequence);
        }

        foreach ($battle->combatants as $combatant) {
            $hull = $state->hull[$combatant->combatant_key];
            if ($combatant->hull !== $hull) {
                $combatant->update(['hull' => $hull]);
            }
        }

        $battle->update(['state' => $state->toArray(), 'version' => $battle->version + 1]);

        if ($state->isOver()) {
            $this->finalize->execute($battle);
        }
    }

    /** @param  list<CombatEvent>  $events */
    private function recordEvents(Battle $battle, ?BattleAction $action, array $events, int &$sequence): void
    {
        foreach ($events as $event) {
            $battle->events()->create([
                'battle_action_id' => $action?->id,
                'sequence' => ++$sequence,
                'type' => $event->type,
                'payload' => $event->payload,
            ]);
        }
    }
}
