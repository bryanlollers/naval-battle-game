<?php

namespace App\Models;

use App\Catalogs\MissionCatalog;
use App\Catalogs\WorldCatalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** A salvage ship away on a salvage mission until completes_on_day, carrying the gold it will pay on return. */
#[Fillable(['player_id', 'salvage_ship_id', 'mission_id', 'days', 'gold', 'completes_on_day'])]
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
            'days' => $this->days,
            'gold' => $this->gold,
            'completesOnDay' => $this->completes_on_day,
        ];
    }

    protected function casts(): array
    {
        return ['salvage_ship_id' => 'integer', 'days' => 'integer', 'gold' => 'integer', 'completes_on_day' => 'integer'];
    }
}
