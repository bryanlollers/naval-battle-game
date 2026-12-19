<?php

namespace Tests\Unit;

use App\Catalogs\ExpeditionCatalog;
use App\Enums\ExpeditionNodeType;
use App\Enums\WeaponRarity;
use PHPUnit\Framework\TestCase;

class ExpeditionCatalogTest extends TestCase
{
    public function test_stat_point_limit_rises_every_ten_acts_from_act_eleven(): void
    {
        $catalog = new ExpeditionCatalog;
        $expected = [1 => 20, 10 => 20, 11 => 30, 15 => 30, 20 => 30, 21 => 40, 30 => 40, 31 => 50, 51 => 70, 60 => 70];

        foreach ($expected as $act => $limit) {
            $this->assertSame($limit, $catalog->maxStatPoints($act), "Act {$act}");
        }
    }

    public function test_next_stat_point_increase_act(): void
    {
        $catalog = new ExpeditionCatalog;

        $this->assertSame(11, $catalog->nextStatPointsAct(1));
        $this->assertSame(11, $catalog->nextStatPointsAct(10));
        $this->assertSame(21, $catalog->nextStatPointsAct(11));
        $this->assertSame(21, $catalog->nextStatPointsAct(20));
        $this->assertSame(31, $catalog->nextStatPointsAct(21));
    }

    public function test_primary_bonuses_follow_the_cumulative_table(): void
    {
        $catalog = new ExpeditionCatalog;
        $expected = [
            1 => [0, 0, 0, 0], 5 => [0, 0, 0, 0], 6 => [2, 1, 0, 0], 10 => [10, 5, 0, 0], 15 => [20, 10, 0, 0],
            16 => [23, 10, 3, 2], 20 => [35, 10, 15, 10], 30 => [65, 10, 45, 30], 31 => [70, 10, 50, 33],
            50 => [165, 10, 145, 90], 51 => [172, 10, 152, 94], 60 => [235, 10, 215, 130], 100 => [715, 10, 695, 390],
            150 => [1765, 10, 1745, 940], 200 => [3315, 10, 3295, 1740],
        ];

        foreach ($expected as $act => [$hull, $attackPercent, $attack, $defense]) {
            $bonuses = $catalog->enemyBonuses($act);
            $this->assertSame([$hull, $attackPercent, $attack, $defense, 0], [$bonuses['hullPercent'], $bonuses['attackPercent'], $bonuses['attack'], $bonuses['defense'], $bonuses['defensePercent']], "Act {$act}");
        }
    }

    public function test_secondary_bonuses_rise_every_five_acts_from_act_sixteen(): void
    {
        $catalog = new ExpeditionCatalog;
        $expected = [
            15 => [0, 0, 0, 0, 0, 0], 16 => [1, 1, 1, 2, 1, 1], 21 => [2, 2, 2, 4, 2, 2], 30 => [3, 3, 3, 6, 3, 3],
            31 => [5, 4, 5, 9, 4, 4], 41 => [9, 6, 9, 15, 6, 6], 51 => [13, 8, 13, 21, 8, 8], 101 => [33, 18, 33, 51, 18, 18],
        ];

        foreach ($expected as $act => $values) {
            $bonuses = $catalog->enemyBonuses($act);
            $this->assertSame($values, array_map(fn (string $stat) => $bonuses[$stat], ['accuracy', 'evasion', 'criticalChance', 'criticalDamage', 'criticalResistance', 'speed']), "Act {$act}");
        }
    }

    public function test_equipment_phases_and_fleet_threats_follow_the_act(): void
    {
        $catalog = new ExpeditionCatalog;

        $this->assertSame([WeaponRarity::Common, 0, 0], [$catalog->enemyWeaponRarity(1), $catalog->enemyEnhancement(1), $catalog->enemyUpgrades(1)->hull]);
        $this->assertSame([WeaponRarity::Rare, 3, 3], [$catalog->enemyWeaponRarity(4), $catalog->enemyEnhancement(4), $catalog->enemyUpgrades(4)->bulkheads]);
        $this->assertSame([WeaponRarity::Legendary, 10, 10], [$catalog->enemyWeaponRarity(11), $catalog->enemyEnhancement(11), $catalog->enemyUpgrades(11)->sails]);
        $this->assertSame([WeaponRarity::Legendary, 10], [$catalog->enemyWeaponRarity(200), $catalog->enemyEnhancement(200)]);

        $phases = [1 => 'fleet-assembly', 6 => 'build-development', 11 => 'build-validation', 16 => 'endgame', 37 => 'survival', 51 => 'nightmare', 100 => 'nightmare', 101 => 'infinite-abyss'];
        foreach ($phases as $act => $phase) {
            $this->assertSame($phase, $catalog->phase($act));
        }

        $this->assertSame([0, 0, 100], [$catalog->specializationChance(ExpeditionNodeType::Battle, 11), $catalog->specializationChance(ExpeditionNodeType::Battle, 10), $catalog->specializationChance(ExpeditionNodeType::Boss, 11)]);
        $this->assertSame([50, 100, 25, 100], [$catalog->specializationChance(ExpeditionNodeType::Elite, 11), $catalog->specializationChance(ExpeditionNodeType::Elite, 16), $catalog->specializationChance(ExpeditionNodeType::Battle, 16), $catalog->specializationChance(ExpeditionNodeType::Battle, 31)]);
        $this->assertSame([0, 1, 2, 3], [$catalog->fleetModifierCount(30), $catalog->fleetModifierCount(31), $catalog->fleetModifierCount(51), $catalog->fleetModifierCount(101)]);
        $this->assertSame([[], ['deadeye'], ['deadeye', 'armor-piercing']], [$catalog->bossSkills('black-lantern', 50), $catalog->bossSkills('black-lantern', 51), $catalog->bossSkills('black-lantern', 101)]);
    }

    public function test_fleet_bonuses_add_specialization_and_modifiers_to_the_act_schedule(): void
    {
        $bonuses = (new ExpeditionCatalog)->fleetBonuses(50, 'fortress', ['ruthless']);

        $this->assertSame([185, 25, 10, 145, 90], [$bonuses['hullPercent'], $bonuses['attackPercent'], $bonuses['defensePercent'], $bonuses['attack'], $bonuses['defense']]);
    }

    public function test_stat_limits_and_level_caps(): void
    {
        $catalog = new ExpeditionCatalog;

        $this->assertSame(20, $catalog->maxStatPoints(10));
        $this->assertSame(30, $catalog->maxStatPoints(11));
        $this->assertSame(50, $catalog->maxLevel(16));
    }
}
