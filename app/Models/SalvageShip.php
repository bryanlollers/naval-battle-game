<?php

namespace App\Models;

use App\Catalogs\MissionCatalog;
use App\Catalogs\WorldCatalog;
use App\Enums\SalvageShipSize;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['size', 'completes_on_day'])]
class SalvageShip extends Model
{
    public const MAX_PER_PLAYER = 4;

    public function sellPrice(): int
    {
        return intdiv($this->size->buildCost() * OwnedShip::SELL_PERCENT, 100);
    }

    public function dispatch(): HasOne
    {
        return $this->hasOne(SalvageDispatch::class);
    }

    public function isBuilt(int $currentDay): bool
    {
        return $currentDay >= $this->completes_on_day;
    }

    public function summary(MissionCatalog $missions, WorldCatalog $world): array
    {
        return [
            'id' => $this->id,
            'size' => $this->size->value,
            'name' => $this->size->shipName(),
            'completesOnDay' => $this->completes_on_day,
            'sellPrice' => $this->sellPrice(),
            'dispatch' => $this->dispatch?->summary($missions, $world),
        ];
    }

    protected function casts(): array
    {
        return ['size' => SalvageShipSize::class, 'completes_on_day' => 'integer'];
    }
}
