<?php

namespace App\Data;

use App\Enums\ShipFaction;
use App\Enums\ShipType;

final readonly class ShipDesign
{
    public function __construct(
        public string $id,
        public string $name,
        public ShipType $type,
        public ShipFaction $faction,
        public string $role,
        public string $visualDescription,
        public ShipStats $baseStats,
    ) {}
}
