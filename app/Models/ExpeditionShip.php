<?php

namespace App\Models;

use App\Catalogs\ShipCatalog;
use App\Combat\Combatant;
use App\Data\ShipDesign;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Enums\ShipPart;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use LogicException;

#[Fillable(['design_id', 'name', 'position', 'hull', 'sunk', 'hull_level', 'armor_plating', 'rudder', 'sails', 'bulkheads', 'weapon_design_id', 'weapon_enhancement'])]
class ExpeditionShip extends Model
{
    public $timestamps = false;

    public function expedition(): BelongsTo
    {
        return $this->belongsTo(Expedition::class);
    }

    public function upgrades(): ShipUpgrades
    {
        return new ShipUpgrades((int) $this->hull_level, (int) $this->armor_plating, (int) $this->rudder, (int) $this->sails, (int) $this->bulkheads);
    }

    public static function partColumn(ShipPart $part): string
    {
        return $part === ShipPart::Hull ? 'hull_level' : $part->column();
    }

    public function design(): ShipDesign
    {
        return app(ShipCatalog::class)->find($this->design_id) ?? throw new LogicException('Unknown expedition ship design.');
    }

    public function maxHull(): int
    {
        return Combatant::effectiveStats($this->design()->baseStats, $this->upgrades(), $this->expedition->mastery())->hullPoints;
    }

    public function canUpgrade(ShipPart $part): bool
    {
        return $this->upgrades()->level($part) < ShipUpgrades::MAX_LEVEL;
    }

    public function upgradePart(ShipPart $part): void
    {
        if (! $this->canUpgrade($part)) {
            throw ValidationException::withMessages(['shipId' => "{$this->name}'s {$part->label()} is fully upgraded."]);
        }

        $missing = $this->maxHull() - $this->hull;
        $column = self::partColumn($part);
        $this->{$column} += 1;
        $this->hull = max(1, $this->maxHull() - $missing);
        $this->save();
    }

    public function repair(int $percent): void
    {
        $this->update(['hull' => min($this->maxHull(), $this->hull + intdiv($this->maxHull() * $percent, 100))]);
    }

    public function damage(int $percent): void
    {
        $this->update(['hull' => max(1, $this->hull - intdiv($this->maxHull() * $percent, 100))]);
    }

    public function canEnhanceWeapon(): bool
    {
        return $this->weapon_enhancement < WeaponDesign::MAX_ENHANCEMENT;
    }

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'hull' => 'integer',
            'sunk' => 'boolean',
            'hull_level' => 'integer',
            'armor_plating' => 'integer',
            'rudder' => 'integer',
            'sails' => 'integer',
            'bulkheads' => 'integer',
            'weapon_enhancement' => 'integer',
        ];
    }
}
