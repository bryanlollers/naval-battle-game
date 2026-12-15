<?php

namespace App\Models;

use App\Catalogs\MissionCatalog;
use App\Catalogs\WorldCatalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** A fleet away on a salvage mission until completes_at, carrying the gold it will pay on return. */
#[Fillable(['player_id', 'mission_id', 'hours', 'gold', 'completes_at'])]
class SalvageDispatch extends Model
{
    /** JSON for the frontend, naming the region being salvaged. */
    public function summary(MissionCatalog $missions, WorldCatalog $world): array
    {
        $mission = $missions->find($this->mission_id) ?? throw new LogicException('Unknown salvage mission.');
        $subarea = $world->findSubarea((string) $mission->subareaId) ?? throw new LogicException('Unknown salvage region.');

        return [
            'missionId' => $this->mission_id,
            'regionName' => $subarea->name,
            'hours' => $this->hours,
            'gold' => $this->gold,
            'startedAt' => $this->created_at->toIso8601String(),
            'completesAt' => $this->completes_at->toIso8601String(),
        ];
    }

    public function isComplete(): bool
    {
        return $this->completes_at->isPast();
    }

    protected function casts(): array
    {
        return ['hours' => 'integer', 'gold' => 'integer', 'completes_at' => 'datetime'];
    }
}
