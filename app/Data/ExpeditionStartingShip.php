<?php

namespace App\Data;

use App\Enums\ShipType;
use InvalidArgumentException;

final readonly class ExpeditionStartingShip
{
    public function __construct(
        public ShipType $shipType,
        public string $weaponDesignId,
        public array $upgrades,
    ) {
        foreach ($upgrades as $key => $level) {
            if (! is_int($level) || $level < 0) {
                throw new InvalidArgumentException("Invalid starting upgrade level for [{$key}].");
            }
        }
    }

    public function level(string $upgrade): int
    {
        return $this->upgrades[$upgrade] ?? 0;
    }
}
