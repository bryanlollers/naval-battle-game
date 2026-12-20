<?php

namespace Tests\Unit;

use App\Actions\BuildBossFleet;
use App\Actions\RollEnemyShip;
use App\Catalogs\BossCatalog;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Catalogs\WorldCatalog;
use App\Combat\Combatant;
use App\Data\MasteryAllocations;
use App\Data\ShipTypeMastery;
use App\Enums\BossRole;
use App\Enums\MissionType;
use App\Enums\ShipFaction;
use PHPUnit\Framework\TestCase;

class BossCatalogTest extends TestCase
{
    public function test_every_sea_has_one_boss_whose_references_exist(): void
    {
        $bosses = new BossCatalog;
        $missions = new MissionCatalog;
        $weapons = new WeaponCatalog;
        $playerSkills = new CaptainSkillCatalog;

        $seas = (new WorldCatalog)->seas();
        $this->assertSame(array_map(fn ($sea) => $sea->id, $seas), array_map(fn ($boss) => $boss->seaId, $bosses->all()));

        foreach ($seas as $sea) {
            $boss = $bosses->forSea($sea->id);
            $mission = $missions->find($boss->missionId);
            $this->assertSame(MissionType::Boss, $mission->type);
            $this->assertSame($sea->id, $mission->seaId);
            $this->assertSame($sea->bossLevel, $boss->requiredLevel);
            $this->assertSame($sea->bossLevel, $boss->flagship()->level);
            $this->assertSame($boss, $bosses->forMission($boss->missionId));
            $this->assertContains($boss->background, ['day', 'night', 'sunset', 'clear', 'overcast', 'fog', 'rain', 'storm', 'moonlit', 'vortex']);

            foreach ($boss->combatants as $ship) {
                $this->assertNotNull($weapons->find($ship->weaponDesignId), $ship->weaponDesignId);
                $this->assertLessThanOrEqual($boss->requiredLevel, $ship->level);
            }

            foreach ($boss->skills as $skill) {
                $this->assertNull($playerSkills->find($skill->id), "{$skill->id} must stay boss-exclusive.");
            }
        }
    }

    public function test_the_fleets_skills_and_rewards_follow_the_plan(): void
    {
        $bosses = new BossCatalog;

        $this->assertSame([2, 3, 3, 3, 3], array_map(fn ($boss) => count($boss->combatants), $bosses->all()));
        $this->assertSame([2_000, 4_000, 6_000, 8_000, 0], array_map(fn ($boss) => $boss->xp, $bosses->all()));
        $this->assertSame(450_000, array_sum(array_map(fn ($boss) => $boss->gold, $bosses->all())));
        $this->assertSame(
            [['black-broadside'], ['ride-the-winds'], ['iron-bastion', 'reinforced-bulkheads'], ['gathering-storm', 'tempest-barrage'], ['sovereigns-command', 'unbreakable-dominion', 'final-reckoning']],
            array_map(fn ($boss) => array_map(fn ($skill) => $skill->id, $boss->skills), $bosses->all()),
        );
        $this->assertSame(10, $bosses->find('dread-sovereign')->flagship()->weaponEnhancement);
    }

    public function test_sea_boss_fleets_apply_mastery_by_role_after_flagship_multipliers(): void
    {
        $boss = (new BossCatalog)->find('black-lantern');
        [$escort, $flagship] = (new BuildBossFleet)->execute($boss, ShipFaction::RoyalLionArmada);

        $this->assertSame(['e1', 1, 'Beacon Stalker', 'blackwake-brotherhood-sloop', BossRole::Escort, 8], [$escort->id, $escort->position, $escort->name, $escort->designId, $escort->role, $escort->level]);
        $this->assertSame(['e2', 2, 'blackwake-brotherhood-brig', BossRole::Flagship], [$flagship->id, $flagship->position, $flagship->designId, $flagship->role]);
        $this->assertSame('heavy-cannon', $flagship->weapon->designId);

        $brig = RollEnemyShip::upgradesFor(10)->applyTo((new ShipCatalog)->find('blackwake-brotherhood-brig')->type);
        [$expeditionEscort, $expedition] = (new BuildBossFleet)->execute($boss, ShipFaction::RoyalLionArmada, applySeaMastery: false);
        $this->assertSame((int) round($brig->hullPoints * 1.4), $expedition->stats->hullPoints);
        $this->assertSame((int) round($brig->attack * 1.1), $expedition->stats->attack);
        $this->assertSame((int) round($brig->defense * 1.05), $expedition->stats->defense);
        $this->assertSame($brig->speed, $expedition->stats->speed);

        $mastery = new MasteryAllocations(array_fill_keys(array_keys(MasteryAllocations::BONUS_PER_POINT), ShipTypeMastery::MAX_POINTS_PER_STAT));
        $expected = $mastery->applyTo($brig->withFlagshipBonus(140, 110, 105));
        $this->assertEquals(Combatant::capped($expected), $flagship->stats);

        $sloop = RollEnemyShip::upgradesFor(8)->applyTo((new ShipCatalog)->find('blackwake-brotherhood-sloop')->type);
        $escortMastery = new MasteryAllocations(array_fill_keys(array_keys(MasteryAllocations::BONUS_PER_POINT), 15));
        $this->assertEquals(Combatant::capped($escortMastery->applyTo($sloop)), $escort->stats);
        $this->assertEquals(Combatant::capped($sloop), $expeditionEscort->stats);
    }

    public function test_the_whole_boss_fleet_sails_the_boss_sheet(): void
    {
        foreach ((new BossCatalog)->all() as $boss) {
            $this->assertFileExists(dirname(__DIR__, 2)."/public/assets/battle/boss-{$boss->id}-se.webp");

            foreach ((new BuildBossFleet)->execute($boss, ShipFaction::BlackwakeBrotherhood) as $ship) {
                $this->assertSame("boss-{$boss->id}-{$ship->shipType->value}", $ship->sprite);
            }
        }
    }

    public function test_a_boss_flies_a_rival_faction_when_the_player_shares_its_own(): void
    {
        $boss = (new BossCatalog)->find('black-lantern');
        $this->assertSame(ShipFaction::BlackwakeBrotherhood, $boss->faction);

        $fleet = (new BuildBossFleet)->execute($boss, ShipFaction::BlackwakeBrotherhood);
        $ships = new ShipCatalog;

        foreach ($fleet as $ship) {
            $this->assertContains($ships->find($ship->designId)->faction, ShipFaction::BlackwakeBrotherhood->rivals());
        }
    }
}
