<?php

namespace App\Actions\Expedition;

use App\Models\Expedition;

final readonly class BeginExpeditionAct
{
    public function __construct(private GenerateExpeditionMap $generateMap) {}

    public function execute(Expedition $expedition, int $act): void
    {
        $expedition->update(['act' => $act, 'current_node_key' => null]);

        foreach ($this->generateMap->execute($expedition->seed, $act) as $node) {
            $expedition->nodes()->create(['act' => $act, ...$node]);
        }
    }
}
