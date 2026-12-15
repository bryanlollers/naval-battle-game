<?php

namespace Tests\Feature;

use App\Data\WeaponDesign;
use App\Enums\WeaponRarity;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoundryTest extends TestCase
{
    use RefreshDatabase;

    public function test_foundry_sells_only_rarities_unlocked_by_progression(): void
    {
        $player = $this->signInPlayer(level: 1, gold: 1_000_000);

        $this->getJson('/api/game')->assertOk()
            ->assertJsonPath('foundry.rarities.0.available', true)
            ->assertJsonPath('foundry.rarities.1.available', false)
            ->assertJsonPath('foundry.rarities.4.unlockSea', 'The Far Horizon Sea')
            ->assertJsonPath('foundry.designs.0.prices.common', 10_000)
            ->assertJsonPath('foundry.designs.0.prices.legendary', 500_000);

        $this->postJson('/api/weapons', ['designId' => 'mortar', 'rarity' => 'uncommon'])
            ->assertUnprocessable()->assertJsonValidationErrors('rarity');
        $this->postJson('/api/weapons', ['designId' => 'no-such-gun', 'rarity' => 'common'])
            ->assertUnprocessable()->assertJsonValidationErrors('designId');

        $this->postJson('/api/weapons', ['designId' => 'mortar', 'rarity' => 'common'])->assertCreated()
            ->assertJsonPath('player.gold', 980_000)
            ->assertJsonPath('weapons.0.designId', 'mortar')
            ->assertJsonPath('weapons.0.shipId', null);

        $player->update(['level' => 40]);
        $this->postJson('/api/weapons', ['designId' => 'mortar', 'rarity' => 'legendary'])
            ->assertUnprocessable()->assertJsonValidationErrors('rarity');
        $this->postJson('/api/weapons', ['designId' => 'mortar', 'rarity' => 'epic'])->assertCreated();

        $player->update(['level' => 41, 'gold' => 999_999]);
        $this->postJson('/api/weapons', ['designId' => 'bombard', 'rarity' => 'legendary'])
            ->assertUnprocessable()->assertJsonValidationErrors('designId');
        $player->update(['gold' => 1_250_000]);
        $this->postJson('/api/weapons', ['designId' => 'bombard', 'rarity' => 'legendary'])->assertCreated()
            ->assertJsonPath('player.gold', 0);
    }

    public function test_weapon_upgrades_cost_gold_and_are_scoped_to_the_player(): void
    {
        $player = $this->signInPlayer(level: 1, gold: 3_000);
        $weapon = $player->weapons()->create(['design_id' => 'standard-cannon', 'rarity' => WeaponRarity::Common]);
        $other = User::factory()->create()->player()->create([
            'name' => 'Other Captain', 'name_key' => 'other captain', 'faction' => 'pirate', 'level' => 1, 'gold' => 1_000_000,
        ]);
        $foreign = $other->weapons()->create(['design_id' => 'standard-cannon', 'rarity' => WeaponRarity::Common]);

        $this->postJson("/api/weapons/{$weapon->id}/enhancements")->assertOk()
            ->assertJsonPath('player.gold', 1_000)
            ->assertJsonPath('weapons.0.enhancement', 1)
            ->assertJsonPath('weapons.0.enhancementCost', 4_000);
        $this->postJson("/api/weapons/{$weapon->id}/enhancements")
            ->assertUnprocessable()->assertJsonValidationErrors('weapon');

        $weapon->update(['enhancement' => WeaponDesign::MAX_ENHANCEMENT]);
        $player->update(['gold' => 1_000_000]);
        $this->postJson("/api/weapons/{$weapon->id}/enhancements")
            ->assertUnprocessable()->assertJsonValidationErrors('weapon');

        $this->postJson("/api/weapons/{$foreign->id}/enhancements")->assertNotFound();
        $this->assertSame(0, $foreign->refresh()->enhancement);
    }

    private function signInPlayer(int $level, int $gold): Player
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user->player()->create([
            'name' => 'Smith Captain', 'name_key' => 'smith captain', 'faction' => 'naval', 'level' => $level, 'gold' => $gold,
        ]);
    }
}
