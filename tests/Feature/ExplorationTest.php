<?php

namespace Tests\Feature;

use App\Actions\AdvanceDay;
use App\Actions\StartSalvage;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExplorationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_starting_sea_is_open_and_lists_its_missions(): void
    {
        $this->signInPlayer(level: 1);

        $this->getJson('/api/exploration')->assertOk()
            ->assertJsonPath('unlockedSeaIds', ['lantern-sea'])
            ->assertJsonPath('defeatedBossIds', [])
            ->assertJsonPath('level', 1)
            ->assertJsonPath('fleets', []);

        $response = $this->getJson('/api/world')->assertOk()
            ->assertJsonCount(5, 'seas')
            ->assertJsonPath('seas.0.id', 'lantern-sea')
            ->assertJsonPath('seas.0.minLevel', 1)
            ->assertJsonPath('seas.0.maxLevel', 10)
            ->assertJsonPath('seas.0.danger', 'low')
            ->assertJsonCount(4, 'seas.1.missions');

        $this->assertSame([
            'beacon-roads-salvage', 'beacon-roads-battle', 'longwake-reach-salvage', 'longwake-reach-battle',
        ], $response->json('seas.0.missions.*.id'));
        $response->assertJsonPath('seas.0.missions.0.summary', 'Comb the shallows below the beacon towers for cargo lost in the fog.')
            ->assertJsonCount(16, 'seas.0.missions.0.rewards')
            ->assertJsonPath('seas.0.missions.0.rewards.0', ['size' => 'small', 'days' => 2, 'gold' => 6_000])
            ->assertJsonPath('seas.0.missions.0.rewards.15', ['size' => 'extra-large', 'days' => 8, 'gold' => 60_000])
            ->assertJsonPath('seas.0.missions.0.minEnemyLevel', null)
            ->assertJsonPath('seas.0.missions.1.minEnemyLevel', 1)
            ->assertJsonPath('seas.0.missions.1.maxEnemyLevel', 5)
            ->assertJsonPath('seas.0.missions.1.rewards', []);
    }

    public function test_each_sea_offers_its_boss_with_requirements_and_rewards(): void
    {
        $this->signInPlayer(level: 9);

        $this->getJson('/api/exploration')->assertOk()
            ->assertJsonPath('gameCompleted', false)
            ->assertJsonPath('level', 9)
            ->assertJsonPath('defeatedBossIds', [])
            ->assertJsonPath('unlockedSeaIds', ['lantern-sea']);
        $this->getJson('/api/world')->assertOk()
            ->assertJsonCount(4, 'seas.0.missions')
            ->assertJsonPath('seas.0.boss.id', 'black-lantern')
            ->assertJsonPath('seas.0.boss.missionId', 'lantern-sea-boss')
            ->assertJsonPath('seas.0.boss.name', 'The Black Lantern')
            ->assertJsonPath('seas.0.boss.minLevel', 10)
            ->assertJsonPath('seas.0.boss.shipCount', 2)
            ->assertJsonPath('seas.0.boss.sprite', ['faction' => 'boss-black-lantern', 'type' => 'brig'])
            ->assertJsonPath('seas.0.boss.xp', 2_000)
            ->assertJsonPath('seas.0.boss.gold', 30_000);
    }

    public function test_a_boss_victory_opens_the_next_sea(): void
    {
        $this->signInPlayer(level: 12);
        Player::sole()->bossVictories()->create(['boss_id' => 'black-lantern']);

        $this->getJson('/api/exploration')->assertOk()
            ->assertJsonPath('defeatedBossIds', ['black-lantern'])
            ->assertJsonPath('unlockedSeaIds', ['lantern-sea', 'trade-wind-sea']);
    }

    public function test_salvage_sends_a_salvage_ship_away_and_pays_gold_when_the_day_arrives(): void
    {
        $this->onboardPlayer();
        $player = Player::sole();
        $gold = $player->gold;
        $skiff = $player->salvageShips()->sole()->id;

        $this->getJson('/api/world')->assertOk()
            ->assertJsonPath('seas.0.missions.0.minLevel', 1)
            ->assertJsonPath('seas.0.missions.2.id', 'longwake-reach-salvage')
            ->assertJsonPath('seas.0.missions.2.minLevel', 6);
        $this->postJson('/api/salvage', ['salvageShipId' => $skiff, 'missionId' => 'longwake-reach-salvage', 'days' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('missionId');
        $this->assertFalse($player->salvageDispatches()->exists());
        $player->update(['level' => 6]);

        $this->postJson('/api/salvage', ['salvageShipId' => $skiff, 'missionId' => 'longwake-reach-salvage', 'days' => 4])->assertCreated()
            ->assertJsonPath('currentDay', 1)
            ->assertJsonPath('salvageShips.0.name', 'Skiff')
            ->assertJsonPath('salvageShips.0.dispatch.missionId', 'longwake-reach-salvage')
            ->assertJsonPath('salvageShips.0.dispatch.days', 4)
            ->assertJsonPath('salvageShips.0.dispatch.gold', 24_000)
            ->assertJsonPath('salvageShips.0.dispatch.completesOnDay', 5)
            ->assertJsonPath('salvageShips.0.dispatch.regionName', 'Longwake Reach')
            ->assertJsonPath('gold', $gold);

        $this->postJson('/api/salvage', ['salvageShipId' => $skiff, 'missionId' => 'beacon-roads-salvage', 'days' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('salvageShipId');

        $this->travel(30)->days();
        $this->getJson('/api/exploration')->assertOk()->assertJsonPath('salvageShips.0.dispatch.completesOnDay', 5)->assertJsonPath('gold', $gold);

        $advance = app(AdvanceDay::class);
        foreach (range(1, 3) as $day) {
            DB::transaction(fn () => $advance->execute(Player::query()->lockForUpdate()->sole()));
        }
        $this->assertSame($gold, $player->refresh()->gold);
        DB::transaction(fn () => $advance->execute(Player::query()->lockForUpdate()->sole()));
        $this->actingAs(User::findOrFail($player->user_id));

        $this->getJson('/api/exploration')->assertOk()
            ->assertJsonPath('currentDay', 5)
            ->assertJsonPath('salvageShips.0.dispatch', null)
            ->assertJsonPath('gold', $gold + 24_000);
        $this->postJson('/api/salvage', ['salvageShipId' => $skiff, 'missionId' => 'longwake-reach-salvage', 'days' => 2])->assertCreated();
    }

    public function test_one_salvage_ship_per_destination_and_ships_salvage_in_parallel(): void
    {
        $this->onboardPlayer();
        $player = Player::sole();
        $skiff = $player->salvageShips()->sole()->id;
        $schooner = $player->salvageShips()->create(['size' => 'medium', 'completes_on_day' => 1])->id;
        $this->postJson('/api/salvage', ['salvageShipId' => $skiff, 'missionId' => 'beacon-roads-salvage', 'days' => 2])->assertCreated();

        $this->postJson('/api/salvage', ['salvageShipId' => $schooner, 'missionId' => 'beacon-roads-salvage', 'days' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors(['missionId' => StartSalvage::OCCUPIED_MESSAGE]);

        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => 'Rival Captain', 'faction' => 'crimson-corsairs', 'confirmed' => true])->assertSuccessful();
        $rivalSkiff = Player::query()->where('name', 'Rival Captain')->sole()->salvageShips()->sole()->id;
        $this->postJson('/api/salvage', ['salvageShipId' => $rivalSkiff, 'missionId' => 'beacon-roads-salvage', 'days' => 2])->assertCreated();

        $this->actingAs(User::findOrFail($player->user_id));
        $player->update(['level' => 6]);
        $this->postJson('/api/salvage', ['salvageShipId' => $schooner, 'missionId' => 'longwake-reach-salvage', 'days' => 6])->assertCreated()
            ->assertJsonPath('salvageShips.1.dispatch.gold', 54_000);
        $this->assertSame(2, $player->salvageDispatches()->count());
    }

    public function test_salvage_rejects_invalid_missions_durations_and_ships(): void
    {
        $this->onboardPlayer();
        $player = Player::sole();
        $skiff = $player->salvageShips()->sole()->id;
        $foreign = User::factory()->create()->player()->create([
            'name' => 'Other Captain', 'name_key' => 'other captain', 'faction' => 'crimson-corsairs', 'level' => 1,
        ])->salvageShips()->create(['size' => 'small', 'completes_on_day' => 1])->id;

        $this->postJson('/api/salvage', ['salvageShipId' => $skiff, 'missionId' => 'beacon-roads-battle', 'days' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('missionId');
        $this->postJson('/api/salvage', ['salvageShipId' => $skiff, 'missionId' => 'whitecap-banks-salvage', 'days' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('missionId');
        foreach ([1, 3, 10] as $days) {
            $this->postJson('/api/salvage', ['salvageShipId' => $skiff, 'missionId' => 'beacon-roads-salvage', 'days' => $days])
                ->assertUnprocessable()->assertJsonValidationErrors('days');
        }
        $this->postJson('/api/salvage', ['salvageShipId' => $foreign, 'missionId' => 'beacon-roads-salvage', 'days' => 2])
            ->assertNotFound();
        $this->postJson('/api/salvage', ['fleetId' => $player->fleets()->sole()->id, 'missionId' => 'beacon-roads-salvage', 'days' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors(['fleetId', 'salvageShipId']);

        $building = $player->salvageShips()->create(['size' => 'medium', 'completes_on_day' => 5])->id;
        $this->postJson('/api/salvage', ['salvageShipId' => $building, 'missionId' => 'beacon-roads-salvage', 'days' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors(['salvageShipId' => 'still under construction']);
        $this->assertFalse($player->salvageDispatches()->exists());
    }

    public function test_combat_ships_stay_free_while_salvage_ships_are_away(): void
    {
        $this->onboardPlayer();
        $player = Player::sole();
        $player->update(['gold' => 1_000_000]);
        $ship = $player->ships()->sole();
        $fleet = $player->fleets()->sole()->id;
        $this->postJson('/api/salvage', ['salvageShipId' => $player->salvageShips()->sole()->id, 'missionId' => 'beacon-roads-salvage', 'days' => 8])
            ->assertCreated();

        $this->postJson("/api/ships/{$ship->id}/upgrades", ['part' => 'hull'])->assertSuccessful();
        $this->putJson("/api/fleets/{$fleet}", ['name' => 'Renamed', 'shipIds' => [$ship->id]])->assertSuccessful();
        $this->postJson('/api/battles', ['fleetId' => $fleet, 'missionId' => 'beacon-roads-battle'])->assertCreated();
    }

    public function test_guests_cannot_view_exploration_or_salvage(): void
    {
        $this->getJson('/api/exploration')->assertUnauthorized();
        $this->getJson('/api/world')->assertUnauthorized();
        $this->postJson('/api/salvage', ['salvageShipId' => 1, 'missionId' => 'beacon-roads-salvage', 'days' => 2])->assertUnauthorized();
    }

    private function onboardPlayer(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => 'Salvage Captain', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertSuccessful();
    }

    private function signInPlayer(int $level): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->player()->create([
            'name' => 'Chart Captain', 'name_key' => 'chart captain', 'faction' => 'royal-lion-armada', 'level' => $level, 'gold' => 0,
        ]);
    }
}
