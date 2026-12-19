<?php

namespace App\Combat;

use App\Data\MasteryAllocations;
use App\Data\ShipDesign;
use App\Data\ShipStats;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Enums\BossRole;
use App\Enums\ShipType;
use InvalidArgumentException;

/** A snapshotted ship in battle. Stats are effective (upgrades applied, capped); live inventory changes never reach it. */
final readonly class Combatant
{
    /** Hard caps on effective stats, in whole percentage points. */
    public const STAT_CAPS = [
        'accuracy' => 150,
        'evasion' => 50,
        'criticalChance' => 50,
        'criticalDamage' => 250,
        'criticalResistance' => 30,
    ];

    /**
     * @param  int  $position  Fleet formation slot, also the initiative tie-break within a side.
     * @param  ?int  $shipId  The owned ship this combatant snapshots; null for enemies.
     * @param  ?BossRole  $role  Its place in a boss fleet; null outside boss encounters.
     * @param  ?string  $sprite  Its sprite when it differs from its design's (a boss fleet's own sheet); null otherwise.
     */
    public function __construct(
        public string $id,
        public Side $side,
        public int $position,
        public string $name,
        public string $designId,
        public ShipType $shipType,
        public int $level,
        public ShipStats $stats,
        public CombatWeapon $weapon,
        public ?int $shipId = null,
        public ?BossRole $role = null,
        public ?string $sprite = null,
    ) {
        if ($stats->hullPoints < 1) {
            throw new InvalidArgumentException("Combatant [{$id}] needs positive hull points.");
        }
    }

    public static function fromShip(
        string $id,
        Side $side,
        int $position,
        string $name,
        ShipDesign $design,
        ShipUpgrades $upgrades,
        WeaponDesign $weapon,
        int $enhancement,
        int $level,
        ?int $shipId = null,
        ?MasteryAllocations $mastery = null,
    ): self {
        return new self(
            id: $id,
            side: $side,
            position: $position,
            name: $name,
            designId: $design->id,
            shipType: $design->type,
            level: $level,
            stats: self::effectiveStats($design->baseStats, $upgrades, $mastery),
            weapon: CombatWeapon::fromDesign($weapon, $enhancement),
            shipId: $shipId,
        );
    }

    public static function effectiveStats(ShipStats $base, ShipUpgrades $upgrades, ?MasteryAllocations $mastery = null): ShipStats
    {
        $stats = $upgrades->applyTo($base);

        return self::capped($mastery === null ? $stats : $mastery->applyTo($stats));
    }

    public static function capped(ShipStats $stats): ShipStats
    {
        $values = get_object_vars($stats);

        foreach (self::STAT_CAPS as $stat => $cap) {
            $values[$stat] = min($values[$stat], $cap);
        }

        return new ShipStats(...$values);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'side' => $this->side->value,
            'position' => $this->position,
            'name' => $this->name,
            'designId' => $this->designId,
            'shipType' => $this->shipType->value,
            'level' => $this->level,
            'stats' => get_object_vars($this->stats),
            'weapon' => $this->weapon->toArray(),
            'shipId' => $this->shipId,
            'role' => $this->role?->value,
            'sprite' => $this->sprite,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            side: Side::from($data['side']),
            position: $data['position'],
            name: $data['name'],
            designId: $data['designId'],
            shipType: ShipType::from($data['shipType']),
            level: $data['level'],
            stats: new ShipStats(...$data['stats']),
            weapon: CombatWeapon::fromArray($data['weapon']),
            shipId: $data['shipId'],
            role: BossRole::tryFrom($data['role'] ?? ''),
            sprite: $data['sprite'] ?? null,
        );
    }
}
