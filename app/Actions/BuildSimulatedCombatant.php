<?php

namespace App\Actions;

use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\Combatant;
use App\Combat\Side;
use App\Data\ShipUpgrades;
use App\Enums\ShipPart;
use Illuminate\Validation\ValidationException;

final readonly class BuildSimulatedCombatant
{
    public function __construct(
        private ShipCatalog $ships,
        private WeaponCatalog $weapons,
    ) {}

    public function execute(array $ship, Side $side, int $position): Combatant
    {
        $field = "{$side->value}.".($position - 1);
        $design = $this->ships->find($ship['designId']) ?? throw ValidationException::withMessages(["{$field}.designId" => 'Unknown ship design.']);
        $weapon = $this->weapons->find($ship['weaponId']) ?? throw ValidationException::withMessages(["{$field}.weaponId" => 'Unknown weapon design.']);
        $levels = array_map(fn (ShipPart $part) => $ship['upgrades'][$part->value] ?? 0, ShipPart::cases());

        return Combatant::fromShip(
            id: ($side === Side::Player ? 'p' : 'e').$position,
            side: $side,
            position: $position,
            name: $ship['name'],
            design: $design,
            upgrades: new ShipUpgrades(...$levels),
            weapon: $weapon,
            enhancement: $ship['enhancement'],
            level: $ship['level'],
        );
    }
}
