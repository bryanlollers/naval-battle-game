<?php

namespace Tests\Unit;

use App\Catalogs\ChallengeCatalog;
use App\Catalogs\CharacterCatalog;
use App\Catalogs\WeaponCatalog;
use App\Data\ChallengeDefinition;
use App\Data\ChallengeShip;
use App\Data\WeaponDesign;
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

    public function test_weapons_are_fixed_and_match_the_ship_level(): void
    {
        $weapons = new WeaponCatalog;

        $this->assertEquals($this->catalog()->all(), $this->catalog()->all());

        foreach ($this->catalog()->all() as $challenge) {
            foreach ($challenge->ships as $ship) {
                $weapon = $weapons->find($ship->loadout->weaponDesignId);
                $this->assertNotNull($weapon);
                if ($challenge->tier <= ChallengeCatalog::SINGLE_TARGET_MAX_TIER) {
                    $this->assertSame(WeaponTargeting::SingleTarget, $weapon->type->targeting);
                }
            }
        }
    }

    public function test_the_boss_flagship_carries_a_maxed_legendary_weapon(): void
    {
        $weapons = new WeaponCatalog;

        foreach (ShipFaction::cases() as $faction) {
            $flagship = $this->catalog()->forFaction($faction)[CharacterCatalog::PER_FACTION - 1]->flagship();

            $this->assertSame(WeaponRarity::Legendary, $weapons->find($flagship->loadout->weaponDesignId)->rarity);
            $this->assertSame(WeaponDesign::MAX_ENHANCEMENT, $flagship->loadout->weaponEnhancement);
        }
    }

    public function test_only_the_boss_flagship_gets_a_bonus_and_rewards_rise_with_tier(): void
    {
        foreach (ShipFaction::cases() as $faction) {
            $roster = $this->catalog()->forFaction($faction);
            $previousXp = 0;

            foreach ($roster as $challenge) {
                $bonus = [$challenge->hullPercent, $challenge->attackPercent, $challenge->defensePercent];
                $expected = $challenge->boss
                    ? [ChallengeCatalog::BOSS_HULL_PERCENT, ChallengeCatalog::BOSS_ATTACK_PERCENT, ChallengeCatalog::BOSS_DEFENSE_PERCENT]
                    : [100, 100, 100];
                $this->assertSame($expected, $bonus);

                $this->assertGreaterThan($previousXp, $challenge->xp);
                $this->assertSame(intdiv($challenge->xp * ChallengeDefinition::REPLAY_REWARD_PERCENT, 100), $challenge->replayXp());
                $this->assertSame(intdiv($challenge->gold * ChallengeDefinition::REPLAY_REWARD_PERCENT, 100), $challenge->replayGold());
                $previousXp = $challenge->xp;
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
