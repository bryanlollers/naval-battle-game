<?php

namespace App\Data;

final readonly class ExpeditionBattleContext
{
    public function __construct(
        public int $expeditionId,
        public int $nodeId,
        public array $shipIds,
        public array $initialHull,
    ) {}
}
