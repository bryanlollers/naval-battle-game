<?php

namespace Tests\Feature;

use App\Data\WeaponDesign;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoundryTest extends TestCase
{
    use RefreshDatabase;

    public function test_foundry_lists_only_unlocked_designs_with_their_fixed_rarity_and_price(): void
    {
        $player = $this->signInPlayer(level: 1, gold: 0);

        $response = $this->getJson('/api/game')->assertOk()
            ->assertJsonCount(10, 'foundry.types')
            ->assertJsonCount(10, 'foundry.designs')
            ->assertJsonPath('foundry.designs.0.designId', 'standard-cannon')
            ->assertJsonPath('foundry.designs.0.rarity', 'common')
            ->assertJsonPath('foundry.designs.0.price', 10_000)
            ->assertJsonPath('foundry.designs.1.designId', 'long-gun');
        $this->assertSame(['common'], array_values(array_unique(array_column($response->json('foundry.designs'), 'rarity'))));

        // Level alone opens nothing: each rarity's sea opens with its predecessor's boss.
        $player->update(['level' => 41]);
        $this->getJson('/api/game')->assertOk()->assertJsonCount(10, 'foundry.designs');

        $this->defeatBosses($player, 'black-lantern', 'windreaver', 'iron-tyrant', 'stormbreaker');
        $this->getJson('/api/game')->assertOk()
            ->assertJsonCount(50, 'foundry.designs')
            ->assertJsonPath('foundry.designs.2.designId', 'ironfang')
            ->assertJsonPath('foundry.designs.2.typeId', 'standard-cannon')
            ->assertJsonPath('foundry.designs.2.rarity', 'rare')
            ->assertJsonPath('foundry.designs.2.icon', 'standard-cannon')
            ->assertJsonPath('foundry.designs.2.baseDamage', 26)
            ->assertJsonPath('foundry.designs.2.accuracy', 90)
            ->assertJsonPath('foundry.designs.2.price', 80_000)
            ->assertJsonPath('foundry.designs.4.designId', 'sovereigns-wrath')
            ->assertJsonPath('foundry.designs.4.price', 500_000);
    }

    public function test_purchases_name_only_the_design_and_respect_unlocks_and_gold(): void
    {
        $player = $this->signInPlayer(level: 1, gold: 1_000_000);

        $this->postJson('/api/weapons', ['designId' => 'reinforced-mortar'])
            ->assertUnprocessable()->assertJsonValidationErrors('designId');
        $this->postJson('/api/weapons', ['designId' => 'no-such-gun'])
            ->assertUnprocessable()->assertJsonValidationErrors('designId');
        $this->postJson('/api/weapons', [])->assertUnprocessable()->assertJsonValidationErrors('designId');

        // A client-supplied rarity is ignored: the design fixes it.
        $this->postJson('/api/weapons', ['designId' => 'mortar', 'rarity' => 'legendary'])->assertCreated()
            ->assertJsonPath('player.gold', 980_000)
            ->assertJsonPath('weapons.0.designId', 'mortar')
            ->assertJsonPath('weapons.0.rarity', 'common')
            ->assertJsonPath('weapons.0.shipId', null);

        $player->update(['level' => 40]);
        $this->defeatBosses($player, 'black-lantern', 'windreaver', 'iron-tyrant');
        $this->postJson('/api/weapons', ['designId' => 'heavens-ruin'])
            ->assertUnprocessable()->assertJsonValidationErrors('designId');
        $this->postJson('/api/weapons', ['designId' => 'thunderfall'])->assertCreated()
            ->assertJsonCount(1, 'weapons')
            ->assertJsonPath('weapons.0.name', 'Thunderfall')
            ->assertJsonPath('weapons.0.rarity', 'epic')
            ->assertJsonPath('weapons.0.typeId', 'mortar');

        $player->update(['level' => 41, 'gold' => 1_249_999]);
        $this->postJson('/api/weapons', ['designId' => 'oceans-wrath'])
            ->assertUnprocessable()->assertJsonValidationErrors('designId');
        $this->defeatBosses($player, 'stormbreaker');
        $player->update(['gold' => 1_250_000]);
        $this->postJson('/api/weapons', ['designId' => 'oceans-wrath'])->assertCreated()
            ->assertJsonPath('player.gold', 0)
            ->assertJsonPath('weapons.0.rarity', 'legendary');
    }

    public function test_weapon_upgrades_cost_gold_and_are_scoped_to_the_player(): void
    {
        $player = $this->signInPlayer(level: 1, gold: 3_000);
        $weapon = $player->weapons()->create(['design_id' => 'standard-cannon']);
        $other = User::factory()->create()->player()->create([
            'name' => 'Other Captain', 'name_key' => 'other captain', 'faction' => 'crimson-corsairs', 'level' => 1, 'gold' => 1_000_000,
        ]);
        $foreign = $other->weapons()->create(['design_id' => 'standard-cannon']);

        $this->postJson("/api/weapons/{$weapon->id}/enhancements")->assertOk()
            ->assertJsonPath('player.gold', 1_000)
            ->assertJsonPath('weapons.0.enhancement', 1)
            ->assertJsonPath('weapons.0.enhancementCost', 4_000);

        $rare = $player->weapons()->create(['design_id' => 'ironfang']);
        $player->update(['gold' => 16_000]);
        $this->postJson("/api/weapons/{$rare->id}/enhancements")->assertOk()
            ->assertJsonPath('player.gold', 0)
            ->assertJsonCount(1, 'weapons')
            ->assertJsonPath('weapons.0.name', 'Ironfang')
            ->assertJsonPath('weapons.0.rarity', 'rare')
            ->assertJsonPath('weapons.0.enhancement', 1);
        $player->update(['gold' => 3_000]);
        $this->postJson("/api/weapons/{$weapon->id}/enhancements")
            ->assertUnprocessable()->assertJsonValidationErrors('weapon');

        $weapon->update(['enhancement' => WeaponDesign::MAX_ENHANCEMENT]);
        $player->update(['gold' => 1_000_000]);
        $this->postJson("/api/weapons/{$weapon->id}/enhancements")
            ->assertUnprocessable()->assertJsonValidationErrors('weapon');

        $this->postJson("/api/weapons/{$foreign->id}/enhancements")->assertNotFound();
        $this->assertSame(0, $foreign->refresh()->enhancement);
    }

    private function defeatBosses(Player $player, string ...$bossIds): void
    {
        foreach ($bossIds as $bossId) {
            $player->bossVictories()->create(['boss_id' => $bossId]);
        }
    }

    private function signInPlayer(int $level, int $gold): Player
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user->player()->create([
            'name' => 'Smith Captain', 'name_key' => 'smith captain', 'faction' => 'royal-lion-armada', 'level' => $level, 'gold' => $gold,
        ]);
    }
}
