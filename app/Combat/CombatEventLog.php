<?php

namespace App\Combat;

final class CombatEventLog
{
    private array $events = [];

    public function emit(CombatEventType $type, array $payload): void
    {
        $this->events[] = new CombatEvent($type, $payload);
    }

    public function clear(): void
    {
        $this->events = [];
    }

    public function flush(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }
}
