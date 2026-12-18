<?php

namespace Tests\Feature;

use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertJsonPath('seas.0.missions.0.durations', [
                ['hours' => 1, 'gold' => 3_000], ['hours' => 2, 'gold' => 6_000],
                ['hours' => 4, 'gold' => 12_000], ['hours' => 8, 'gold' => 24_000],
            ])
            ->assertJsonPath('seas.0.missions.0.minEnemyLevel', null)
            ->assertJsonPath('seas.0.missions.1.minEnemyLevel', 1)
            ->assertJsonPath('seas.0.missions.1.maxEnemyLevel', 5)
            ->assertJsonPath('seas.0.missions.1.durations', []);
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

    public function test_salvage_sends_a_fleet_away_and_pays_gold_on_return(): void
    {
        $this->onboardPlayer();
        $player = Player::sole();
        $gold = $player->gold;
        $fleet = $player->fleets()->sole()->id;
        $this->postJson('/api/fleets')->assertCreated();
        $spare = $player->fleets()->where('name', 'Fleet 2')->sole()->id;

        // Longwake Reach covers levels 6–10.
        $this->getJson('/api/world')->assertOk()
            ->assertJsonPath('seas.0.missions.0.minLevel', 1)
            ->assertJsonPath('seas.0.missions.2.id', 'longwake-reach-salvage')
            ->assertJsonPath('seas.0.missions.2.minLevel', 6);
        $this->postJson('/api/salvage', ['fleetId' => $fleet, 'missionId' => 'longwake-reach-salvage', 'hours' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('missionId');
        $this->assertFalse($player->fleets()->whereHas('salvageDispatch')->exists());
        $player->update(['level' => 6]);

        $this->postJson('/api/salvage', ['fleetId' => $fleet, 'missionId' => 'longwake-reach-salvage', 'hours' => 2])->assertCreated()
            ->assertJsonPath('fleets.0.salvage.missionId', 'longwake-reach-salvage')
            ->assertJsonPath('fleets.0.salvage.hours', 2)
            ->assertJsonPath('fleets.0.salvage.gold', 12_000)
            ->assertJsonPath('fleets.1.salvage', null)
            ->assertJsonPath('gold', $gold);

        $this->postJson('/api/salvage', ['fleetId' => $fleet, 'missionId' => 'beacon-roads-salvage', 'hours' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('fleetId');
        $this->postJson('/api/salvage', ['fleetId' => $spare, 'missionId' => 'beacon-roads-salvage', 'hours' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('fleetId');
        $this->putJson("/api/fleets/{$fleet}", ['name' => 'Fleet 1', 'shipIds' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('shipIds');
        $this->deleteJson("/api/fleets/{$fleet}")->assertUnprocessable()->assertJsonValidationErrors('fleet');
        $this->getJson('/api/game')
            ->assertJsonPath('fleets.0.salvage.regionName', 'Longwake Reach')
            ->assertJsonPath('fleets.0.salvage.completesAt', now()->addHours(2)->toIso8601String());

        $this->travel(2)->hours();
        $this->travel(1)->seconds();

        $this->getJson('/api/exploration')->assertOk()
            ->assertJsonPath('fleets.0.salvage', null)
            ->assertJsonPath('gold', $gold + 12_000);
        $this->postJson('/api/salvage', ['fleetId' => $fleet, 'missionId' => 'beacon-roads-salvage', 'hours' => 1])->assertCreated();
    }

    public function test_salvage_rejects_invalid_missions_durations_and_fleets(): void
    {
        $this->onboardPlayer();
        $fleet = Player::sole()->fleets()->sole()->id;
        $foreign = User::factory()->create()->player()->create([
            'name' => 'Other Captain', 'name_key' => 'other captain', 'faction' => 'crimson-corsairs', 'level' => 1,
        ])->fleets()->create(['name' => 'Fleet 1'])->id;

        $this->postJson('/api/salvage', ['fleetId' => $fleet, 'missionId' => 'beacon-roads-battle', 'hours' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('missionId');
        $this->postJson('/api/salvage', ['fleetId' => $fleet, 'missionId' => 'whitecap-banks-salvage', 'hours' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('missionId');
        $this->postJson('/api/salvage', ['fleetId' => $fleet, 'missionId' => 'beacon-roads-salvage', 'hours' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors('hours');
        $this->postJson('/api/salvage', ['fleetId' => $foreign, 'missionId' => 'beacon-roads-salvage', 'hours' => 1])
            ->assertNotFound();

        $this->putJson("/api/fleets/{$fleet}", ['name' => 'Fleet 1', 'shipIds' => []])->assertOk();
        $this->postJson('/api/salvage', ['fleetId' => $fleet, 'missionId' => 'beacon-roads-salvage', 'hours' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('fleetId');
    }

    public function test_ships_cannot_be_changed_while_their_fleet_is_away_on_salvage(): void
    {
        $this->onboardPlayer();
        $player = Player::sole();
        $player->update(['gold' => 1_000_000]);
        $ship = $player->ships()->sole();
        $spare = $player->weapons()->create(['design_id' => 'standard-cannon'])->id;
        $this->postJson('/api/salvage', ['fleetId' => $player->fleets()->sole()->id, 'missionId' => 'beacon-roads-salvage', 'hours' => 1])
            ->assertCreated();

        $this->postJson("/api/ships/{$ship->id}/upgrades", ['part' => 'hull'])->assertUnprocessable()
            ->assertJsonValidationErrors(['part' => 'Ships cannot be changed while Fleet 1 is away on salvage.']);
        $this->putJson("/api/ships/{$ship->id}/weapon", ['weaponId' => $spare])->assertUnprocessable()->assertJsonValidationErrors('weaponId');
        $this->postJson("/api/weapons/{$ship->owned_weapon_id}/enhancements")->assertUnprocessable()->assertJsonValidationErrors('weapon');
        $this->assertSame(0, $ship->refresh()->hull);

        // A spare weapon is not at sea and can still be enhanced.
        $this->postJson("/api/weapons/{$spare}/enhancements")->assertSuccessful();

        $this->travel(61)->minutes();
        $this->postJson("/api/ships/{$ship->id}/upgrades", ['part' => 'hull'])->assertSuccessful();
        $this->putJson("/api/ships/{$ship->id}/weapon", ['weaponId' => $spare])->assertSuccessful();
    }

    public function test_guests_cannot_view_exploration_or_salvage(): void
    {
        $this->getJson('/api/exploration')->assertUnauthorized();
        $this->getJson('/api/world')->assertUnauthorized();
        $this->postJson('/api/salvage', ['fleetId' => 1, 'missionId' => 'beacon-roads-salvage', 'hours' => 1])->assertUnauthorized();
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
