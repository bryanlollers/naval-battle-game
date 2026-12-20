<?php

namespace App\Catalogs;

use App\Actions\RollEnemyShip;
use App\Data\ChallengeDefinition;
use App\Data\ChallengeShip;
use App\Data\EnemyShip;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Data\WeaponType;
use App\Enums\BossRole;
use App\Enums\ShipFaction;
use App\Enums\ShipType;
use App\Enums\WeaponRarity;
use App\Enums\WeaponTargeting;
use LogicException;

/**
 * Faction Challenge: every captain of CharacterCatalog with a preset fleet of FLEET_SIZE ships of their own faction.
 * Fleets grow stronger with the captain's tier (roster position + 1); the faction boss, the last captain, is strongest.
 * Ships carry the normal enemy upgrades, weapon rarity and enhancement for their level; weapons are fixed, not rolled.
 */
final readonly class ChallengeCatalog
{
    public const FLEET_SIZE = 3;

    /** Levels gained per tier: a tier-N captain's flagship is level N × LEVELS_PER_TIER. */
    public const LEVELS_PER_TIER = 5;

    /** The faction boss's flagship level. */
    public const BOSS_LEVEL = 55;

    /** Escorts sail this many levels below their flagship. */
    public const ESCORT_LEVEL_GAP = 2;

    /** Tiers up to this one carry single-target weapons only, so a new player's fleet is not hit all at once. */
    public const SINGLE_TARGET_MAX_TIER = 3;

    /** The faction boss's flagship hull, attack and defense, in percent of its upgraded value. */
    public const BOSS_HULL_PERCENT = 130;

    public const BOSS_ATTACK_PERCENT = 115;

    public const BOSS_DEFENSE_PERCENT = 115;

    public const BOSS_WEAPON_RARITY = WeaponRarity::Legendary;

    /** First-win rewards per tier. */
    public const GOLD_PER_TIER = 3_000;

    /** The faction boss's first-win reward, in percent of the per-tier reward for their tier. */
    public const BOSS_REWARD_PERCENT = 200;

    /** Fleet ship types by the lowest tier that uses them; the flagship comes last. */
    private const FLEETS_BY_TIER = [
        1 => [ShipType::Sloop, ShipType::Sloop, ShipType::Brig],
        3 => [ShipType::Sloop, ShipType::Brig, ShipType::Brig],
        5 => [ShipType::Brig, ShipType::Frigate, ShipType::Frigate],
        7 => [ShipType::Frigate, ShipType::Frigate, ShipType::Galleon],
        9 => [ShipType::Frigate, ShipType::Galleon, ShipType::Galleon],
    ];

    public function __construct(
        private CharacterCatalog $characters = new CharacterCatalog,
        private ShipCatalog $ships = new ShipCatalog,
        private WeaponCatalog $weapons = new WeaponCatalog,
    ) {}

    /** @return list<ChallengeDefinition> */
    public function all(): array
    {
        return array_merge(...array_map(fn (ShipFaction $faction) => $this->forFaction($faction), ShipFaction::cases()));
    }

    /** @return list<ChallengeDefinition> In roster order; the boss is last. */
    public function forFaction(ShipFaction $faction): array
    {
        return array_map(fn (array $captain) => $this->definition($captain), $this->characters->forFaction($faction));
    }

    public function find(string $captainId): ?ChallengeDefinition
    {
        foreach ($this->all() as $challenge) {
            if ($challenge->captainId === $captainId) {
                return $challenge;
            }
        }

        return null;
    }

    public function forMission(string $missionId): ?ChallengeDefinition
    {
        if (! str_starts_with($missionId, ChallengeDefinition::MISSION_PREFIX)) {
            return null;
        }

        return $this->find(substr($missionId, strlen(ChallengeDefinition::MISSION_PREFIX)));
    }

    /** @param  array{id: string, faction: string, name: string, position: int, boss: bool}  $captain */
    private function definition(array $captain, bool $ensureAccurateEscort = true): ChallengeDefinition
    {
        $tier = $captain['position'] + 1;
        $level = $captain['boss'] ? self::BOSS_LEVEL : $tier * self::LEVELS_PER_TIER;
        $types = self::fleetFor($tier);
        $weaponTypes = $this->presetWeapons($tier);
        if ($ensureAccurateEscort && max($weaponTypes[0]->baseAccuracy, $weaponTypes[1]->baseAccuracy) < 100) {
            $weakerEscort = $weaponTypes[0]->baseAccuracy <= $weaponTypes[1]->baseAccuracy ? 0 : 1;
            $targeting = $tier <= self::SINGLE_TARGET_MAX_TIER ? WeaponTargeting::SingleTarget : WeaponTargeting::DistinctTargets;
            $weaponTypes[$weakerEscort] = collect($this->weapons->types())->first(fn (WeaponType $type) => $type->baseAccuracy >= 100 && $type->targeting === $targeting)
                ?? throw new LogicException("No high-accuracy escort weapon for tier {$tier}.");
        }
        $rewardPercent = $captain['boss'] ? self::BOSS_REWARD_PERCENT : 100;

        $ships = array_map(function (ShipType $type, int $index) use ($captain, $level, $tier, $weaponTypes) {
            $design = $this->ships->find("{$captain['faction']}-{$type->value}")
                ?? throw new LogicException("Faction [{$captain['faction']}] has no {$type->value} design.");
            $flagship = $index === self::FLEET_SIZE - 1;
            $shipLevel = $flagship ? $level : max(1, $level - self::ESCORT_LEVEL_GAP);
            $weaponType = $weaponTypes[$index];

            return new ChallengeShip(
                name: $flagship ? $captain['name'] : $design->name,
                role: $flagship ? BossRole::Flagship : BossRole::Escort,
                shipType: $type,
                loadout: new EnemyShip(
                    designId: $design->id,
                    level: $shipLevel,
                    upgrades: $captain['boss'] ? ShipUpgrades::max() : RollEnemyShip::upgradesFor($shipLevel),
                    weaponDesignId: $this->weapons->design(
                        $weaponType,
                        $captain['boss'] ? self::BOSS_WEAPON_RARITY : RollEnemyShip::rarityFor($shipLevel),
                    )->id,
                    weaponEnhancement: min($tier, WeaponDesign::MAX_ENHANCEMENT),
                ),
            );
        }, $types, array_keys($types));

        return new ChallengeDefinition(
            captainId: $captain['id'],
            faction: ShipFaction::from($captain['faction']),
            name: $captain['name'],
            position: $captain['position'],
            boss: $captain['boss'],
            tier: $tier,
            ships: $ships,
            hullPercent: $captain['boss'] ? self::BOSS_HULL_PERCENT : 100,
            attackPercent: $captain['boss'] ? self::BOSS_ATTACK_PERCENT : 100,
            defensePercent: $captain['boss'] ? self::BOSS_DEFENSE_PERCENT : 100,
            gold: intdiv(self::GOLD_PER_TIER * $tier * $rewardPercent, 100),
        );
    }

    public function forExpedition(string $captainId): ChallengeDefinition
    {
        return $this->definition($this->characters->find($captainId), ensureAccurateEscort: false);
    }

    private function presetWeapons(int $tier): array
    {
        $types = $this->weaponTypesFor($tier);

        return array_map(fn (int $index) => $types[($tier + $index) % count($types)], range(0, self::FLEET_SIZE - 1));
    }

    /** @return list<WeaponType> */
    private function weaponTypesFor(int $tier): array
    {
        $types = $this->weapons->types();
        if ($tier > self::SINGLE_TARGET_MAX_TIER) {
            return $types;
        }

        return array_values(array_filter($types, fn (WeaponType $type) => $type->targeting === WeaponTargeting::SingleTarget));
    }

    /** @return list<ShipType> */
    private static function fleetFor(int $tier): array
    {
        $fleet = [];
        foreach (self::FLEETS_BY_TIER as $fromTier => $types) {
            if ($tier >= $fromTier) {
                $fleet = $types;
            }
        }

        return $fleet;
    }
}
