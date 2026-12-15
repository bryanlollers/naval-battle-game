<?php

namespace App\Combat;

/** One accepted action, who took it, and the events it produced. */
final readonly class ResolvedAction
{
    /** @param  list<CombatEvent>  $events */
    public function __construct(
        public CombatAction $action,
        public Side $side,
        public ?string $combatantId,
        public array $events,
    ) {}
}
