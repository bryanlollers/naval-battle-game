<?php

namespace App\Combat;

/** One resolved outcome, in order, for presentation and replay. Payload keys are camelCase. */
final readonly class CombatEvent
{
    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public CombatEventType $type,
        public array $payload = [],
    ) {}

    /** @return array{type: string, payload: array<string, mixed>} */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'payload' => $this->payload];
    }
}
