<?php

namespace Tests\Unit;

use App\Actions\BuildChallengeFleet;
use App\Catalogs\ChallengeCatalog;
use App\Catalogs\CharacterCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\Combatant;
use App\Data\ChallengeDefinition;
use App\Data\ChallengeShip;
use App\Enums\BossRole;
use App\Enums\ShipFaction;
use App\Enums\WeaponRarity;
use App\Enums\WeaponTargeting;
use PHPUnit\Framework\TestCase;

class ChallengeCatalogTest extends TestCase
{
    private function catalog(): ChallengeCatalog
    {
        return new ChallengeCatalog;
    }

    public function test_every_captain_has_a_challenge(): void
    {
        $this->assertCount(CharacterCatalog::PER_FACTION * count(ShipFaction::cases()), $this->catalog()->all());
    }

    public function test_every_fleet_has_three_ships_of_the_captains_faction(): void
    {
        foreach ($this->catalog()->all() as $challenge) {
            $this->assertCount(ChallengeCatalog::FLEET_SIZE, $challenge->ships);
            foreach ($challenge->ships as $ship) {
                $this->assertSame("{$challenge->faction->value}-{$ship->shipType->value}", $ship->loadout->designId);
            }
            $this->assertSame($challenge->name, $challenge->flagship()->name);
            $this->assertSame(BossRole::Flagship, $challenge->flagship()->role);
        }
    }

    public function test_rosters_grow_harder_up_to_the_boss(): void
    {
        foreach (ShipFaction::cases() as $faction) {
            $roster = $this->catalog()->forFaction($faction);
            $levels = array_map(fn (ChallengeDefinition $c) => $c->level(), $roster);
            $sorted = $levels;
            sort($sorted);

            $this->assertSame($sorted, $levels);
            $this->assertCount(count($levels), array_unique($levels));

            $boss = $roster[CharacterCatalog::PER_FACTION - 1];
            $this->assertTrue($boss->boss);
            $this->assertSame(ChallengeCatalog::BOSS_LEVEL, $boss->level());
            $this->assertSame(['frigate', 'galleon', 'galleon'], array_map(fn (ChallengeShip $s) => $s->shipType->value, $boss->ships));
        }
    }

    public function test_equipment_progresses_with_each_challenge_tier(): void
    {
        $weapons = new WeaponCatalog;

        $this->assertEquals($this->catalog()->all(), $this->catalog()->all());

        foreach ($this->catalog()->all() as $challenge) {
            foreach ($challenge->ships as $ship) {
                $weapon = $weapons->find($ship->loadout->weaponDesignId);
                $this->assertNotNull($weapon);
                $this->assertSame($challenge->tier, $ship->loadout->weaponEnhancement);
                $this->assertSame(WeaponRarity::cases()[intdiv($challenge->tier - 1, 2)], $weapon->rarity);
                $partLevel = $challenge->boss || $ship === $challenge->flagship() ? $challenge->tier : $challenge->tier - 1;
                $this->assertSame(array_fill(0, 5, $partLevel), array_values(get_object_vars($ship->loadout->upgrades)));
                if ($challenge->tier <= ChallengeCatalog::SINGLE_TARGET_MAX_TIER) {
                    $this->assertSame(WeaponTargeting::SingleTarget, $weapon->type->targeting);
                }
            }
        }
    }

    public function test_every_challenge_has_a_full_accuracy_escort_without_changing_the_flagship(): void
    {
        $catalog = $this->catalog();
        $weapons = new WeaponCatalog;
        foreach ($catalog->all() as $challenge) {
            $escorts = array_filter($challenge->ships, fn (ChallengeShip $ship) => $ship->role === BossRole::Escort);
            $this->assertGreaterThanOrEqual(100, max(array_map(fn (ChallengeShip $ship) => $weapons->find($ship->loadout->weaponDesignId)->type->baseAccuracy, $escorts)));
            $preset = $catalog->forExpedition($challenge->captainId);
            $this->assertSame($preset->flagship()->loadout->weaponDesignId, $challenge->flagship()->loadout->weaponDesignId);
        }
    }

    public function test_every_ship_gets_tier_mastery_after_flagship_bonuses_and_before_caps(): void
    {
        $designs = new ShipCatalog;
        $builder = new BuildChallengeFleet;
        foreach ($this->catalog()->all() as $challenge) {
            $fleet = $builder->execute($challenge, mastery: $challenge->mastery());
            $withoutMastery = $builder->execute($challenge);
            foreach ($challenge->ships as $index => $ship) {
                $design = $designs->find($ship->loadout->designId);
                $stats = $ship->loadout->upgrades->applyTo($design->type);
                if ($challenge->boss && $ship === $challenge->flagship()) {
                    $stats = $stats->withFlagshipBonus(130, 115, 115);
                }
                $this->assertEquals(Combatant::capped($stats), $withoutMastery[$index]->stats);
                foreach (get_object_vars($stats) as $stat => $base) {
                    $bonus = $challenge->tier * ($stat === 'hullPoints' ? 10 : 2);
                    $this->assertSame(min($base + $bonus, Combatant::STAT_CAPS[$stat] ?? PHP_INT_MAX), $fleet[$index]->stats->$stat);
                }
            }
        }
    }

    public function test_only_the_boss_flagship_gets_a_bonus_and_rewards_rise_with_tier(): void
    {
        foreach (ShipFaction::cases() as $faction) {
            $roster = $this->catalog()->forFaction($faction);
            $previousGold = 0;

            foreach ($roster as $challenge) {
                $bonus = [$challenge->hullPercent, $challenge->attackPercent, $challenge->defensePercent];
                $expected = $challenge->boss
                    ? [ChallengeCatalog::BOSS_HULL_PERCENT, ChallengeCatalog::BOSS_ATTACK_PERCENT, ChallengeCatalog::BOSS_DEFENSE_PERCENT]
                    : [100, 100, 100];
                $this->assertSame($expected, $bonus);

                $this->assertGreaterThan($previousGold, $challenge->gold);
                $this->assertSame(intdiv($challenge->gold * ChallengeDefinition::REPLAY_REWARD_PERCENT, 100), $challenge->replayGold());
                $previousGold = $challenge->gold;
            }
        }
    }

    public function test_it_finds_a_challenge_by_captain_and_by_mission(): void
    {
        $catalog = $this->catalog();
        $challenge = $catalog->find('crimson-corsairs-3');

        $this->assertNotNull($challenge);
        $this->assertSame('challenge-crimson-corsairs-3', $challenge->missionId());
        $this->assertEquals($challenge, $catalog->forMission('challenge-crimson-corsairs-3'));
        $this->assertNull($catalog->find('nobody'));
        $this->assertNull($catalog->forMission('crimson-corsairs-3'));
    }
}
