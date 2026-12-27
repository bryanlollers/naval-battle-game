<?php

namespace App\Catalogs;

use App\Data\CaptainSkill;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Enums\ExpeditionNodeType;
use App\Enums\ExpeditionRewardKind;
use App\Enums\ShipPart;
use App\Enums\ShipType;
use App\Enums\WeaponRarity;

final readonly class ExpeditionCatalog
{
    public const STARTING_CURRENCY = 100;

    public const FULL_FLEET_STARTING_CURRENCY = 50;

    public const MAX_SHIPS = 3;

    public const MIN_STARTING_SHIPS = 2;

    public const SHIP_POINT_BUDGET = 8;

    public const SHIP_POINT_COSTS = ['sloop' => 2, 'brig' => 3, 'frigate' => 4, 'galleon' => 5];

    public const UNUSED_SHIP_POINT_CURRENCY = 25;

    public const STARTING_UPGRADE_POINTS = 6;

    public const STARTING_UPGRADE_CAP = 2;

    public const BASE_STAT_POINT_LIMIT = 20;

    public const STAT_POINT_LIMIT_STEP = 10;

    public const ACTS_PER_STAT_POINT_STEP = 10;

    public const STARTER_WEAPON_RARITY = 'common';

    public const STARTER_SKILL_EXCLUSIONS = [];

    public const WEAPON_ENHANCEMENT_UPGRADE = 'weapon-enhancement';

    public const INVENTORY_LIMIT = 5;

    public const REPAIR_PERCENT = 40;

    public const FLEET_REPAIR_PERCENT = 15;

    public const HULL_RECOVERY_PERCENT = 30;

    public const LAYERS = 7;

    public const SUPPLY_LAYER = self::LAYERS - 1;

    public const ROWS = 3;

    public const REPAIR_LAYER = 3;

    public const ELITE_FREE_ROW = 1;

    public const LIGHT_ELITE_ESCORTS_REMOVED = 1;

    public const ELITE_MAX_LEVEL = PlayerProgressionCatalog::MAX_LEVEL;

    public const STOP_WEIGHTS_BY_LAYER = [
        1 => ['battle' => 55, 'treasure' => 15, 'event' => 15, 'shop' => 15],
        2 => ['battle' => 50, 'elite' => 20, 'treasure' => 15, 'event' => 15],
        4 => ['battle' => 60, 'elite' => 25, 'event' => 15],
        5 => ['battle' => 50, 'elite' => 25, 'treasure' => 10, 'shop' => 15],
    ];

    public const HARBOR_STOP_WEIGHTS = ['repair' => 50, 'shop' => 25, 'treasure' => 25];

    public const TREASURE_CURRENCY = 40;

    public const WINDFALL_CURRENCY = [20, 50];

    public const STORM_DAMAGE_PERCENT = 10;

    public const EVENT_OUTCOME_WEIGHTS = ['windfall' => 40, 'storm' => 30, 'salvage' => 30];

    public const ACT_CLEAR_REPAIR_PERCENT = 50;

    public const ENEMY_LEVELS_PER_ACT = 6;

    public const ACT_CLEAR_LEVELS = 1;

    public const LEVELS_PER_STOP = 1;

    public const BOSS_LEVELS_ABOVE_ENEMIES = 2;

    public const SHOP_ITEMS = 4;

    public const SHOP_PRICES = [
        'enhancement' => 40,
        'part-upgrade' => 35,
        'skill' => 80,
        'hull-recovery' => 25,
    ];

    public const SHOP_RECRUIT_PRICES = ['sloop' => 60, 'brig' => 80, 'frigate' => 100, 'galleon' => 140];

    public const SHOP_WEAPON_PRICES = ['common' => 35, 'uncommon' => 65, 'rare' => 110, 'epic' => 170, 'legendary' => 250];

    public const LEVELS_PER_BATTLE = 1;

    public const LEVELS_PER_ELITE = 2;

    public const BATTLE_CURRENCY = 25;

    public const ELITE_CURRENCY = 60;

    public const BOSS_CURRENCY = 150;

    public const OFFER_CHOICES = 3;

    public const ELITE_OFFER_CHOICES = 4;

    public const BOSS_ROTATION = ['black-lantern', 'windreaver', 'iron-tyrant', 'stormbreaker', 'dread-sovereign'];

    public const ENEMY_LEVELS_BY_LAYER = [
        0 => [1, 2],
        1 => [2, 3],
        2 => [3, 4],
        3 => [4, 5],
        4 => [5, 7],
        5 => [6, 8],
    ];

    public const ENEMY_FLEET_SIZE_WEIGHTS_BY_LAYER = [
        0 => [1 => 100],
        1 => [1 => 60, 2 => 40],
        2 => [1 => 30, 2 => 60, 3 => 10],
        3 => [2 => 70, 3 => 30],
        4 => [2 => 50, 3 => 50],
        5 => [2 => 40, 3 => 60],
    ];

    public const ENEMY_SHIP_WEIGHTS = ['sloop' => 35, 'brig' => 35, 'frigate' => 25, 'galleon' => 5];

    public const REWARD_RARITY_WEIGHTS_BY_ACT = [
        1 => ['common' => 70, 'uncommon' => 30],
        2 => ['common' => 45, 'uncommon' => 45, 'rare' => 10],
        3 => ['common' => 20, 'uncommon' => 50, 'rare' => 30],
        4 => ['uncommon' => 50, 'rare' => 40, 'epic' => 10],
        5 => ['uncommon' => 25, 'rare' => 55, 'epic' => 20],
        6 => ['rare' => 55, 'epic' => 40, 'legendary' => 5],
        8 => ['rare' => 25, 'epic' => 55, 'legendary' => 20],
    ];

    public const PREMIUM_REWARD_ACT_BONUS = 1;

    public const PRE_ENHANCED_PERCENT = 20;

    public const MAX_PRE_ENHANCEMENT = 5;

    public const RECRUIT_RARITY_BY_ACT = [1 => 'common', 3 => 'uncommon', 5 => 'rare', 8 => 'epic'];

    public const BOSS_ESCORTS_REMOVED_BY_ACT = [2 => ['Gale Runner']];

    public const PHASES_BY_ACT = [
        1 => 'fleet-assembly',
        6 => 'build-development',
        11 => 'build-validation',
        16 => 'endgame',
        31 => 'survival',
        51 => 'nightmare',
        101 => 'infinite-abyss',
    ];

    public const ENEMY_WEAPON_RARITY_BY_ACT = [1 => 'common', 2 => 'uncommon', 4 => 'rare', 6 => 'epic', 9 => 'legendary'];

    public const EARLY_SCALING_ACT = 6;

    public const EARLY_SCALING_LAST_ACT = 15;

    public const EARLY_HULL_PERCENT_PER_ACT = 2;

    public const EARLY_ATTACK_PERCENT_PER_ACT = 1;

    public const PRIMARY_GROWTH_BY_ACT = [
        16 => ['hullPercent' => 3, 'attack' => 3, 'defense' => 2],
        31 => ['hullPercent' => 5, 'attack' => 5, 'defense' => 3],
    ];

    public const TIERED_GROWTH_ACT = 51;

    public const TIERED_GROWTH_ACTS = 10;

    public const TIERED_GROWTH_BASE = ['hullPercent' => 7, 'attack' => 7, 'defense' => 4];

    public const TIERED_GROWTH_STEP = ['hullPercent' => 2, 'attack' => 2, 'defense' => 1];

    public const SECONDARY_SCALING_ACT = 16;

    public const SECONDARY_STEP_ACTS = 5;

    public const SECONDARY_LATE_ACT = 31;

    public const SECONDARY_EARLY_PER_STEP = ['accuracy' => 1, 'evasion' => 1, 'criticalChance' => 1, 'criticalDamage' => 2, 'criticalResistance' => 1, 'speed' => 1];

    public const SECONDARY_LATE_PER_STEP = ['accuracy' => 2, 'evasion' => 1, 'criticalChance' => 2, 'criticalDamage' => 3, 'criticalResistance' => 1, 'speed' => 1];

    public const BONUS_STATS = ['hullPercent', 'attackPercent', 'defensePercent', 'attack', 'defense', 'accuracy', 'evasion', 'criticalChance', 'criticalDamage', 'criticalResistance', 'speed'];

    public const SPECIALIZATIONS = [
        'fortress' => ['hullPercent' => 20, 'defensePercent' => 10],
        'assassin' => ['criticalChance' => 5, 'criticalDamage' => 15],
        'phantom' => ['evasion' => 5, 'speed' => 3],
        'artillery' => ['attackPercent' => 15],
        'hunter' => ['accuracy' => 10, 'attackPercent' => 5],
        'vanguard' => ['speed' => 5, 'attackPercent' => 5],
    ];

    public const BOSS_SPECIALIZATIONS = [
        'black-lantern' => 'hunter',
        'windreaver' => 'phantom',
        'iron-tyrant' => 'fortress',
        'stormbreaker' => 'artillery',
        'dread-sovereign' => 'assassin',
    ];

    public const SPECIALIZATION_ACT = 11;

    public const BATTLE_SPECIALIZATION_CHANCE_BY_ACT = [1 => 0, 16 => 25, 21 => 50, 26 => 75, 31 => 100];

    public const ELITE_SPECIALIZATION_CHANCE_BY_ACT = [1 => 0, 11 => 50, 16 => 100];

    public const FLEET_MODIFIERS = [
        'reinforced-hull' => ['hullPercent' => 25],
        'armor-plating' => ['defensePercent' => 15],
        'sharpshooter' => ['accuracy' => 10],
        'deadly-volley' => ['criticalDamage' => 20],
        'veteran-crew' => ['speed' => 5],
        'ruthless' => ['attackPercent' => 15],
    ];

    public const FLEET_MODIFIERS_BY_ACT = [1 => 0, 31 => 1, 51 => 2, 101 => 3];

    public const BOSS_SKILLS_BY_ACT = [
        'black-lantern' => [51 => ['deadeye'], 101 => ['deadeye', 'armor-piercing']],
        'windreaver' => [51 => ['evasive-maneuver'], 101 => ['evasive-maneuver', 'rapid-reload']],
        'iron-tyrant' => [51 => ['defensive-formation'], 101 => ['defensive-formation', 'emergency-repairs']],
        'stormbreaker' => [51 => ['full-broadside'], 101 => ['full-broadside', 'rally-the-fleet']],
        'dread-sovereign' => [51 => ['rally-the-fleet'], 101 => ['rally-the-fleet', 'last-stand']],
    ];

    public const RECRUIT_SHIP_TYPES = [ShipType::Sloop, ShipType::Brig, ShipType::Frigate];

    public const LATE_RECRUIT_SHIP_TYPES = [ShipType::Sloop, ShipType::Brig, ShipType::Frigate, ShipType::Galleon];

    public const GALLEON_RECRUIT_MIN_LAYER = 3;

    public const RECRUIT_WEAPONS = ['sloop' => 'long-gun', 'brig' => 'standard-cannon', 'frigate' => 'heavy-cannon', 'galleon' => 'bombard'];

    public function maxStatPoints(int $act): int
    {
        $steps = intdiv(max(1, $act) - 1, self::ACTS_PER_STAT_POINT_STEP);

        return self::BASE_STAT_POINT_LIMIT + self::STAT_POINT_LIMIT_STEP * $steps;
    }

    public function nextStatPointsAct(int $act): int
    {
        return $act + self::ACTS_PER_STAT_POINT_STEP - (($act - 1) % self::ACTS_PER_STAT_POINT_STEP);
    }

    public function shipPointCost(ShipType $type): int
    {
        return self::SHIP_POINT_COSTS[$type->value];
    }

    public function startingCurrency(int $ships, int $shipPointsUsed): int
    {
        $base = $ships >= self::MAX_SHIPS ? self::FULL_FLEET_STARTING_CURRENCY : self::STARTING_CURRENCY;

        return $base + max(0, self::SHIP_POINT_BUDGET - $shipPointsUsed) * self::UNUSED_SHIP_POINT_CURRENCY;
    }

    public function starterWeapons(): array
    {
        return array_values(array_filter(
            app(WeaponCatalog::class)->all(),
            fn (WeaponDesign $design) => $design->rarity->value === self::STARTER_WEAPON_RARITY,
        ));
    }

    public function starterSkills(): array
    {
        return array_values(array_filter(
            app(CaptainSkillCatalog::class)->universal(),
            fn (CaptainSkill $skill) => ! in_array($skill->id, self::STARTER_SKILL_EXCLUSIONS, true),
        ));
    }

    public function upgradeKeys(): array
    {
        return [...array_map(fn (ShipPart $part) => $part->value, ShipPart::cases()), self::WEAPON_ENHANCEMENT_UPGRADE];
    }

    public function maxUpgradeLevel(string $upgrade): int
    {
        return $upgrade === self::WEAPON_ENHANCEMENT_UPGRADE ? WeaponDesign::MAX_ENHANCEMENT : ShipUpgrades::MAX_LEVEL;
    }

    public function recruitWeapon(ShipType $type, int $act): string
    {
        $weapons = app(WeaponCatalog::class);
        $type = $weapons->find(self::RECRUIT_WEAPONS[$type->value])->type;

        return $weapons->design($type, WeaponRarity::from(self::byAct(self::RECRUIT_RARITY_BY_ACT, $act)))->id;
    }

    public function bossEscortsRemoved(int $act): array
    {
        return self::BOSS_ESCORTS_REMOVED_BY_ACT[$act] ?? [];
    }

    public function completedRotations(int $act): int
    {
        return intdiv($act - 1, count(self::BOSS_ROTATION));
    }

    public function phase(int $act): string
    {
        return self::byAct(self::PHASES_BY_ACT, $act);
    }

    public function enemyWeaponRarity(int $act): WeaponRarity
    {
        return WeaponRarity::from(self::byAct(self::ENEMY_WEAPON_RARITY_BY_ACT, $act));
    }

    public function enemyEnhancement(int $act): int
    {
        return min(WeaponDesign::MAX_ENHANCEMENT, max(0, $act - 1));
    }

    public function enemyUpgrades(int $act): ShipUpgrades
    {
        $level = min(ShipUpgrades::MAX_LEVEL, max(0, $act - 1));

        return new ShipUpgrades($level, $level, $level, $level, $level);
    }

    public function enemyBonuses(int $act): array
    {
        $bonuses = array_fill_keys(self::BONUS_STATS, 0);

        $earlyActs = max(0, min($act, self::EARLY_SCALING_LAST_ACT) - self::EARLY_SCALING_ACT + 1);
        $bonuses['hullPercent'] = $earlyActs * self::EARLY_HULL_PERCENT_PER_ACT;
        $bonuses['attackPercent'] = $earlyActs * self::EARLY_ATTACK_PERCENT_PER_ACT;

        $starts = array_keys(self::PRIMARY_GROWTH_BY_ACT);
        foreach ($starts as $index => $from) {
            $until = ($starts[$index + 1] ?? self::TIERED_GROWTH_ACT) - 1;
            $acts = max(0, min($act, $until) - $from + 1);
            foreach (self::PRIMARY_GROWTH_BY_ACT[$from] as $stat => $perAct) {
                $bonuses[$stat] += $acts * $perAct;
            }
        }

        $tieredActs = max(0, $act - self::TIERED_GROWTH_ACT + 1);
        $tiers = intdiv($tieredActs, self::TIERED_GROWTH_ACTS);
        $remaining = $tieredActs % self::TIERED_GROWTH_ACTS;
        foreach (self::TIERED_GROWTH_BASE as $stat => $base) {
            $step = self::TIERED_GROWTH_STEP[$stat];
            $completed = self::TIERED_GROWTH_ACTS * ($base * $tiers + intdiv($step * $tiers * ($tiers - 1), 2));
            $bonuses[$stat] += $completed + $remaining * ($base + $step * $tiers);
        }

        $steps = $act < self::SECONDARY_SCALING_ACT ? 0 : intdiv($act - self::SECONDARY_SCALING_ACT, self::SECONDARY_STEP_ACTS) + 1;
        $earlySteps = intdiv(self::SECONDARY_LATE_ACT - self::SECONDARY_SCALING_ACT, self::SECONDARY_STEP_ACTS);
        $lateSteps = max(0, $steps - $earlySteps);
        $earlySteps = min($steps, $earlySteps);
        foreach (self::SECONDARY_EARLY_PER_STEP as $stat => $perStep) {
            $bonuses[$stat] += $earlySteps * $perStep + $lateSteps * self::SECONDARY_LATE_PER_STEP[$stat];
        }

        return $bonuses;
    }

    public function specializationChance(ExpeditionNodeType $type, int $act): int
    {
        return match ($type) {
            ExpeditionNodeType::Boss => $act >= self::SPECIALIZATION_ACT ? 100 : 0,
            ExpeditionNodeType::Elite => self::byAct(self::ELITE_SPECIALIZATION_CHANCE_BY_ACT, $act),
            default => self::byAct(self::BATTLE_SPECIALIZATION_CHANCE_BY_ACT, $act),
        };
    }

    public function fleetModifierCount(int $act): int
    {
        return self::byAct(self::FLEET_MODIFIERS_BY_ACT, $act);
    }

    public function bossSkills(string $bossId, int $act): array
    {
        $table = self::BOSS_SKILLS_BY_ACT[$bossId] ?? [];

        return $table === [] || $act < array_key_first($table) ? [] : self::byAct($table, $act);
    }

    public function fleetBonuses(int $act, ?string $specialization, array $modifiers): array
    {
        $bonuses = $this->enemyBonuses($act);
        foreach ($this->bonusEffects($specialization, $modifiers) as $bonus) {
            foreach ($bonus['effects'] as $stat => $value) {
                $bonuses[$stat] += $value;
            }
        }

        return $bonuses;
    }

    public function bonusEffects(?string $specialization, array $modifiers): array
    {
        return [
            ...($specialization === null ? [] : [['id' => $specialization, 'kind' => 'specialization', 'effects' => self::SPECIALIZATIONS[$specialization]]]),
            ...array_map(fn (string $id) => ['id' => $id, 'kind' => 'modifier', 'effects' => self::FLEET_MODIFIERS[$id]], $modifiers),
        ];
    }

    public function eliteEscortsRemoved(int $act, int $layer): int
    {
        return $act === 1 && $layer < self::REPAIR_LAYER ? self::LIGHT_ELITE_ESCORTS_REMOVED : 0;
    }

    public function bossId(int $act): string
    {
        return self::BOSS_ROTATION[($act - 1) % count(self::BOSS_ROTATION)];
    }

    public function bossLevel(int $act): int
    {
        $strongest = $this->enemyLevels($act, array_key_last(self::ENEMY_LEVELS_BY_LAYER))[1];

        return min(PlayerProgressionCatalog::MAX_LEVEL, $strongest + self::BOSS_LEVELS_ABOVE_ENEMIES);
    }

    public function enemyLevels(int $act, int $layer): array
    {
        $offset = ($act - 1) * self::ENEMY_LEVELS_PER_ACT;

        return array_map(
            fn (int $level) => min(PlayerProgressionCatalog::MAX_LEVEL, $level + $offset),
            self::ENEMY_LEVELS_BY_LAYER[$layer],
        );
    }

    public function maxLevel(int $act): int
    {
        return $this->bossLevel($act);
    }

    public function shopPrice(ExpeditionRewardKind $kind, array $details): int
    {
        return match ($kind) {
            ExpeditionRewardKind::Weapon => self::SHOP_WEAPON_PRICES[app(WeaponCatalog::class)->find($details['weaponDesignId'])->rarity->value],
            ExpeditionRewardKind::Recruit => self::SHOP_RECRUIT_PRICES[$details['shipType']],
            default => self::SHOP_PRICES[$kind->value],
        };
    }

    public function rarityWeights(int $act, bool $premium): array
    {
        return self::byAct(self::REWARD_RARITY_WEIGHTS_BY_ACT, $premium ? $act + self::PREMIUM_REWARD_ACT_BONUS : $act);
    }

    private static function byAct(array $table, int $act): mixed
    {
        $value = reset($table);
        foreach ($table as $from => $entry) {
            if ($act >= $from) {
                $value = $entry;
            }
        }

        return $value;
    }
}
