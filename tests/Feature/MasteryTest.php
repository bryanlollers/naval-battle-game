<?php

namespace Tests\Feature;

use App\Actions\RollEnemyShip;
use App\Catalogs\BossCatalog;
use App\Catalogs\PlayerProgressionCatalog;
use App\Catalogs\ShipCatalog;
use App\Combat\Combatant;
use App\Data\MasteryAllocations;
use App\Data\ShipStats;
use App\Data\ShipTypeMastery;
use App\Data\ShipUpgrades;
use App\Enums\ShipType;
use App\Models\Battle;
use App\Models\BattleCombatant;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class MasteryTest extends TestCase
{
    use RefreshDatabase;

    private function onboardPlayer(int $level = 1, int $gold = 0): Player
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => 'Mastery Captain', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertSuccessful();
        $player = Player::query()->where('name', 'Mastery Captain')->sole();
        $player->update(['level' => $level, 'gold' => $gold]);

        return $player;
    }

    private function allocations(array $points = []): array
    {
        $zero = array_fill_keys(array_keys(MasteryAllocations::BONUS_PER_POINT), 0);

        return array_combine(
            array_map(fn (ShipType $type) => $type->value, ShipType::cases()),
            array_map(fn (ShipType $type) => [...$zero, ...($points[$type->value] ?? [])], ShipType::cases()),
        );
    }

    private function starterType(Player $player): string
    {
        return (new ShipCatalog)->find($player->ships()->sole()->design_id)->type->value;
    }

    private function otherType(string $type): string
    {
        return $type === 'sloop' ? 'brig' : 'sloop';
    }

    private function base(Player $player): ShipStats
    {
        return (new ShipCatalog)->find($player->ships()->sole()->design_id)->baseStats;
    }

    public function test_earned_points_follow_the_level(): void
    {
        $player = $this->onboardPlayer();
        $this->assertSame(0, $player->masteryEarned());
        $this->getJson('/api/game')->assertOk()
            ->assertJsonPath('player.mastery.earned', 0)
            ->assertJsonPath('player.mastery.available', 0)
            ->assertJsonPath('player.mastery.maxPerStat', 20)
            ->assertJsonPath('player.mastery.shipTypes.0.type', 'sloop')
            ->assertJsonPath('player.mastery.shipTypes.3.type', 'galleon')
            ->assertJsonPath('player.mastery.shipTypes.0.allocations.hullPoints', 0)
            ->assertJsonPath('player.mastery.resetCost', 0);

        $player->update(['level' => 2]);
        $this->assertSame(5, $player->masteryEarned());

        $player->update(['level' => PlayerProgressionCatalog::MAX_LEVEL]);
        $this->assertSame(245, $player->masteryEarned());

        $player->update(['level' => 3, 'experience' => 0]);
        $gained = $player->gainExperience(500 + 600 + 700, new PlayerProgressionCatalog);
        $this->assertSame(3, $gained);
        $this->assertSame(25, $player->masteryEarned());
    }

    public function test_allocations_apply_only_to_their_ship_type(): void
    {
        $player = $this->onboardPlayer(level: 50);
        $type = $this->starterType($player);
        $other = $this->otherType($type);
        $base = $this->base($player);

        $this->putJson('/api/mastery', ['allocations' => $this->allocations([$other => ['attack' => 20]])])->assertOk()
            ->assertJsonPath('player.mastery.allocated', 20)
            ->assertJsonPath('player.mastery.available', 225)
            ->assertJsonPath('player.mastery.resetCost', 4000)
            ->assertJsonPath('ships.0.stats.attack', $base->attack);

        $response = $this->putJson('/api/mastery', ['allocations' => $this->allocations([$other => ['attack' => 20], $type => ['attack' => 7]])])->assertOk()
            ->assertJsonPath('ships.0.stats.attack', $base->attack + 7)
            ->assertJsonPath('ships.0.upgradedStats.attack', $base->attack);

        $entries = collect($response->json('player.mastery.shipTypes'))->keyBy('type');
        $this->assertSame(['allocated' => 20, 'resetCost' => 4000, 'attack' => 20, 'bonus' => 20], [
            'allocated' => $entries[$other]['allocated'], 'resetCost' => $entries[$other]['resetCost'],
            'attack' => $entries[$other]['allocations']['attack'], 'bonus' => $entries[$other]['bonuses']['attack'],
        ]);
        $this->assertSame(7, $entries[$type]['allocated']);
        $this->assertEquals([$other => ['attack' => 20], $type => ['attack' => 7]], $player->fresh()->mastery_allocations);
    }

    public function test_each_stat_adds_its_bonus_after_upgrades_and_respects_caps(): void
    {
        $player = $this->onboardPlayer(level: 50);
        $type = $this->starterType($player);
        $ship = $player->ships()->sole();
        $ship->forceFill(['hull' => 5])->save();
        $base = $this->base($player);
        $upgraded = (new ShipUpgrades(hull: 5))->applyTo(ShipType::from($type));

        $this->putJson('/api/mastery', ['allocations' => $this->allocations([$type => [
            'hullPoints' => 10, 'defense' => 3, 'accuracy' => 20, 'evasion' => 2, 'speed' => 2,
            'criticalChance' => 2, 'criticalDamage' => 2, 'criticalResistance' => 2,
        ]])])->assertOk();

        $stats = $this->getJson('/api/game')->json('ships.0.stats');
        $this->assertSame($upgraded->hullPoints + 50, $stats['hullPoints']);
        $this->assertSame($base->defense + 3, $stats['defense']);
        $this->assertSame(min($base->accuracy + 20, Combatant::STAT_CAPS['accuracy']), $stats['accuracy']);
        $this->assertSame(min($base->evasion + 2, Combatant::STAT_CAPS['evasion']), $stats['evasion']);
        $this->assertSame($base->speed + 2, $stats['speed']);
        $this->assertSame(min($base->criticalChance + 2, Combatant::STAT_CAPS['criticalChance']), $stats['criticalChance']);
        $this->assertSame(min($base->criticalDamage + 2, Combatant::STAT_CAPS['criticalDamage']), $stats['criticalDamage']);
        $this->assertSame(min($base->criticalResistance + 2, Combatant::STAT_CAPS['criticalResistance']), $stats['criticalResistance']);
    }

    public function test_permanent_accuracy_and_evasion_cap_after_upgrades_and_mastery(): void
    {
        $base = ShipType::Sloop;
        $upgrades = new ShipUpgrades(rudder: 10);

        foreach ([19 => 108, 20 => 109] as $points => $accuracy) {
            $this->assertSame($accuracy, Combatant::effectiveStats($base, $upgrades, new MasteryAllocations(['accuracy' => $points]))->accuracy);
        }

        foreach ([19 => 69, 20 => 70] as $points => $evasion) {
            $this->assertSame($evasion, Combatant::effectiveStats($base, $upgrades, new MasteryAllocations(['evasion' => $points]))->evasion);
        }

        $this->expectException(InvalidArgumentException::class);
        new ShipTypeMastery(['sloop' => ['evasion' => 21]]);
    }

    public function test_the_per_stat_limit_applies_to_each_stat_and_type(): void
    {
        $this->onboardPlayer(level: 50);

        foreach (['sloop', 'galleon'] as $type) {
            foreach (['hullPoints', 'speed'] as $stat) {
                $this->putJson('/api/mastery', ['allocations' => $this->allocations([$type => [$stat => 21]])])
                    ->assertUnprocessable()->assertJsonValidationErrors("allocations.{$type}.{$stat}");
            }
        }

        $this->putJson('/api/mastery', ['allocations' => $this->allocations([
            'sloop' => ['hullPoints' => 20, 'speed' => 20], 'galleon' => ['hullPoints' => 20, 'speed' => 20],
        ])])->assertOk()->assertJsonPath('player.mastery.allocated', 80);
    }

    public function test_invalid_allocations_are_rejected(): void
    {
        $player = $this->onboardPlayer(level: 2);

        $this->putJson('/api/mastery', ['allocations' => [...$this->allocations(), 'schooner' => []]])->assertUnprocessable();
        $luck = $this->allocations();
        $luck['brig']['luck'] = 1;
        $this->putJson('/api/mastery', ['allocations' => $luck])->assertUnprocessable();
        $this->putJson('/api/mastery', ['allocations' => $this->allocations(['brig' => ['attack' => -1]])])->assertUnprocessable();
        $this->putJson('/api/mastery', ['allocations' => $this->allocations(['brig' => ['attack' => 1.5]])])->assertUnprocessable();
        $missingType = $this->allocations();
        unset($missingType['frigate']);
        $this->putJson('/api/mastery', ['allocations' => $missingType])->assertUnprocessable();
        $missingStat = $this->allocations();
        unset($missingStat['brig']['speed']);
        $this->putJson('/api/mastery', ['allocations' => $missingStat])->assertUnprocessable();

        $this->putJson('/api/mastery', ['allocations' => $this->allocations(['brig' => ['attack' => 3]])])->assertOk();
        $this->putJson('/api/mastery', ['allocations' => $this->allocations(['brig' => ['attack' => 2], 'sloop' => ['attack' => 1]])])
            ->assertUnprocessable()->assertJsonValidationErrors('allocations');
        $this->putJson('/api/mastery', ['allocations' => $this->allocations(['brig' => ['attack' => 3], 'sloop' => ['speed' => 2]])])->assertOk()
            ->assertJsonPath('player.mastery.available', 0);

        $this->assertSame(['sloop' => ['speed' => 2], 'brig' => ['attack' => 3]], $player->fresh()->mastery_allocations);
    }

    public function test_the_shared_budget_spans_every_ship_type(): void
    {
        $this->onboardPlayer(level: 3);

        $this->putJson('/api/mastery', ['allocations' => $this->allocations([
            'sloop' => ['attack' => 3], 'brig' => ['attack' => 3], 'frigate' => ['attack' => 3], 'galleon' => ['attack' => 2],
        ])])->assertUnprocessable()->assertJsonValidationErrors('allocations');

        $this->putJson('/api/mastery', ['allocations' => $this->allocations([
            'sloop' => ['attack' => 3], 'brig' => ['attack' => 3], 'frigate' => ['attack' => 3], 'galleon' => ['attack' => 1],
        ])])->assertOk()->assertJsonPath('player.mastery.available', 0);
    }

    public function test_a_ship_type_reset_charges_only_its_points(): void
    {
        $player = $this->onboardPlayer(level: 11, gold: 5000);
        $this->putJson('/api/mastery', ['allocations' => $this->allocations(['sloop' => ['hullPoints' => 10], 'brig' => ['attack' => 5]])])->assertOk();

        $response = $this->postJson('/api/mastery/reset', ['shipType' => 'brig'])->assertOk()
            ->assertJsonPath('player.gold', 4000)
            ->assertJsonPath('player.mastery.allocated', 10)
            ->assertJsonPath('player.mastery.available', 40);
        $this->assertSame(0, collect($response->json('player.mastery.shipTypes'))->firstWhere('type', 'brig')['allocated']);

        $this->postJson('/api/mastery/reset', ['shipType' => 'brig'])->assertUnprocessable()->assertJsonValidationErrors('mastery');
        $this->postJson('/api/mastery/reset', ['shipType' => 'galleon'])->assertUnprocessable()->assertJsonValidationErrors('mastery');
        $this->assertSame(4000, $player->fresh()->gold);
        $this->assertSame(['sloop' => ['hullPoints' => 10]], $player->fresh()->mastery_allocations);
    }

    public function test_reset_all_charges_every_point_and_cannot_repeat(): void
    {
        $player = $this->onboardPlayer(level: 11, gold: 12000);
        $this->putJson('/api/mastery', ['allocations' => $this->allocations(['sloop' => ['hullPoints' => 10], 'galleon' => ['speed' => 5]])])->assertOk();

        $this->postJson('/api/mastery/reset', ['shipType' => 'all'])->assertOk()
            ->assertJsonPath('player.gold', 9000)
            ->assertJsonPath('player.mastery.allocated', 0)
            ->assertJsonPath('player.mastery.available', 50);

        $this->postJson('/api/mastery/reset', ['shipType' => 'all'])->assertUnprocessable()->assertJsonValidationErrors('mastery');
        $this->assertSame(9000, $player->fresh()->gold);
        $this->assertSame([], $player->fresh()->mastery_allocations);
    }

    public function test_resets_need_enough_gold_and_a_valid_selection(): void
    {
        $player = $this->onboardPlayer(level: 11, gold: 1500);
        $this->putJson('/api/mastery', ['allocations' => $this->allocations(['sloop' => ['attack' => 5], 'frigate' => ['attack' => 10]])])->assertOk();

        $this->postJson('/api/mastery/reset')->assertUnprocessable()->assertJsonValidationErrors('shipType');
        $this->postJson('/api/mastery/reset', ['shipType' => 'schooner'])->assertUnprocessable()->assertJsonValidationErrors('shipType');
        $this->postJson('/api/mastery/reset', ['shipType' => 'frigate'])->assertUnprocessable()->assertJsonValidationErrors('mastery');
        $this->postJson('/api/mastery/reset', ['shipType' => 'all'])->assertUnprocessable()->assertJsonValidationErrors('mastery');
        $this->assertSame(1500, $player->fresh()->gold);

        $this->postJson('/api/mastery/reset', ['shipType' => 'sloop'])->assertOk()->assertJsonPath('player.gold', 500);
    }

    public function test_new_ships_receive_their_type_bonuses(): void
    {
        $player = $this->onboardPlayer(level: 10, gold: 100000);
        $this->putJson('/api/mastery', ['allocations' => $this->allocations(['sloop' => ['speed' => 4], 'brig' => ['speed' => 9]])])->assertOk();

        $built = collect($this->postJson('/api/ships', ['type' => 'sloop'])->assertCreated()->json('ships'))->sortByDesc('id')->first();
        $this->assertSame('sloop', $built['type']);
        $this->assertSame($built['upgradedStats']['speed'] + 4, $built['stats']['speed']);
    }

    public function test_battles_snapshot_type_mastery_stats(): void
    {
        $player = $this->onboardPlayer(level: 10, gold: 100000);
        $type = $this->starterType($player);
        $base = $this->base($player);
        $this->putJson('/api/mastery', ['allocations' => $this->allocations([$type => ['attack' => 5], $this->otherType($type) => ['attack' => 20]])])->assertOk();

        $this->postJson('/api/battles', ['fleetId' => $player->fleets()->sole()->id, 'missionId' => 'beacon-roads-battle'])->assertCreated();
        $snapshot = BattleCombatant::query()->where('combatant_key', 'p1')->sole()->snapshot;
        $this->assertSame($base->attack + 5, $snapshot['stats']['attack']);
        $enemy = BattleCombatant::query()->where('combatant_key', 'e1')->sole()->snapshot;

        $this->putJson('/api/mastery', ['allocations' => $this->allocations([$type => ['attack' => 9], $this->otherType($type) => ['attack' => 20]])])->assertOk();
        $this->postJson('/api/mastery/reset', ['shipType' => 'all'])->assertOk();
        $this->assertSame($base->attack + 5, BattleCombatant::query()->where('combatant_key', 'p1')->sole()->snapshot['stats']['attack']);
        $this->assertSame($enemy, BattleCombatant::query()->where('combatant_key', 'e1')->sole()->snapshot);
    }

    public function test_battle_enemies_receive_their_seas_mastery_in_both_subareas(): void
    {
        $player = $this->onboardPlayer(level: 50);
        foreach ((new BossCatalog)->all() as $boss) {
            $player->bossVictories()->create(['boss_id' => $boss->id]);
        }

        $ships = new ShipCatalog;
        $fleetId = $player->fleets()->sole()->id;
        foreach ([
            0 => ['beacon-roads', 'longwake-reach'],
            5 => ['whitecap-banks', 'crosswind-passage'],
            10 => ['black-current', 'the-wreckfields'],
            15 => ['squall-line', 'thunderhead-reach'],
            20 => ['the-last-soundings', 'the-uncharted-deep'],
        ] as $points => $subareas) {
            $mastery = new MasteryAllocations(array_fill_keys(array_keys(MasteryAllocations::BONUS_PER_POINT), $points));
            foreach ($subareas as $subarea) {
                $this->postJson('/api/battles', ['fleetId' => $fleetId, 'missionId' => $subarea.'-battle'])->assertCreated();
                $enemies = BattleCombatant::query()->where('combatant_key', 'like', 'e%')->get();
                $this->assertNotEmpty($enemies);
                foreach ($enemies as $enemy) {
                    $snapshot = $enemy->snapshot;
                    $base = $ships->find($snapshot['designId'])->type;
                    $upgrades = $subarea === 'beacon-roads' ? new ShipUpgrades : RollEnemyShip::upgradesFor($snapshot['level']);
                    $expected = Combatant::effectiveStats($base, $upgrades, $mastery);
                    $this->assertEquals(get_object_vars($expected), $snapshot['stats'], $subarea);
                }

                BattleCombatant::query()->delete();
                Battle::query()->delete();
            }
        }
    }

    public function test_challenges_and_bosses_use_type_mastery_stats(): void
    {
        $player = $this->onboardPlayer(level: 10);
        $type = $this->starterType($player);
        $base = $this->base($player);
        $this->putJson('/api/mastery', ['allocations' => $this->allocations([$type => ['defense' => 7], $this->otherType($type) => ['defense' => 20]])])->assertOk();

        $this->postJson('/api/battles', ['fleetId' => $player->fleets()->sole()->id, 'missionId' => 'challenge-crimson-corsairs-1'])->assertCreated();
        $this->assertSame($base->defense + 7, BattleCombatant::query()->where('combatant_key', 'p1')->sole()->snapshot['stats']['defense']);

        BattleCombatant::query()->delete();
        Battle::query()->delete();
        $this->postJson('/api/battles', ['fleetId' => $player->fleets()->sole()->id, 'missionId' => 'lantern-sea-boss'])->assertCreated();
        $this->assertSame($base->defense + 7, BattleCombatant::query()->where('combatant_key', 'p1')->sole()->snapshot['stats']['defense']);
    }

    public function test_battle_rewards_report_mastery_points_for_every_level_gained(): void
    {
        $player = $this->onboardPlayer(level: 10);
        $id = $this->postJson('/api/battles', ['fleetId' => $player->fleets()->sole()->id, 'missionId' => 'beacon-roads-battle'])->assertCreated()->json('id');
        Battle::query()->findOrFail($id)->update(['levels_gained' => 3]);

        $this->getJson("/api/battles/{$id}")->assertOk()
            ->assertJsonPath('rewards.levelsGained', 3)
            ->assertJsonPath('rewards.masteryPoints', 15);
    }

    public function test_mastery_requires_a_player(): void
    {
        $this->putJson('/api/mastery', ['allocations' => $this->allocations()])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->putJson('/api/mastery', ['allocations' => $this->allocations()])->assertForbidden();
        $this->postJson('/api/mastery/reset', ['shipType' => 'all'])->assertForbidden();
    }
}
