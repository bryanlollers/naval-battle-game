<?php

namespace Tests\Feature;

use App\Catalogs\WeaponCatalog;
use App\Data\WeaponDesign;
use App\Models\OwnedWeapon;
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

    public function test_unequipped_weapons_can_be_stashed_and_stashed_weapons_cannot_be_equipped(): void
    {
        $player = $this->signInPlayer(level: 1, gold: 0);
        $equipped = $player->weapons()->create(['design_id' => 'standard-cannon']);
        $ship = $player->ships()->create([
            'design_id' => 'royal-lion-armada-brig', 'name' => 'Brig', 'owned_weapon_id' => $equipped->id, 'completes_at' => now(),
        ]);
        $spare = $player->weapons()->create(['design_id' => 'standard-cannon']);
        $foreign = User::factory()->create()->player()->create([
            'name' => 'Other Captain', 'name_key' => 'other captain', 'faction' => 'crimson-corsairs', 'level' => 1, 'gold' => 0,
        ])->weapons()->create(['design_id' => 'standard-cannon']);

        $this->postJson("/api/weapons/{$spare->id}/stash")->assertOk()
            ->assertJsonPath('weapons.0.id', $spare->id)
            ->assertJsonPath('weapons.0.stashed', true);
        $this->postJson("/api/weapons/{$spare->id}/stash")->assertUnprocessable()->assertJsonValidationErrors('weaponId');
        $this->postJson("/api/weapons/{$equipped->id}/stash")->assertUnprocessable()->assertJsonValidationErrors('weaponId');
        $this->postJson("/api/weapons/{$foreign->id}/stash")->assertNotFound();
        $this->assertFalse($foreign->refresh()->stashed);

        $this->putJson("/api/ships/{$ship->id}/weapon", ['weaponId' => $spare->id])
            ->assertUnprocessable()->assertJsonValidationErrors('weaponId');
        $this->postJson("/api/weapons/{$spare->id}/enhancements")->assertUnprocessable()->assertJsonValidationErrors('weapon');
        $this->assertSame($equipped->id, $ship->refresh()->owned_weapon_id);

        for ($i = 1; $i < OwnedWeapon::STASH_CAPACITY; $i++) {
            $player->weapons()->create(['design_id' => 'standard-cannon', 'stashed' => true]);
        }
        $extra = $player->weapons()->create(['design_id' => 'standard-cannon']);
        $this->postJson("/api/weapons/{$extra->id}/stash")->assertUnprocessable()->assertJsonValidationErrors('weaponId');
    }

    public function test_weapons_and_ships_cannot_be_added_while_the_inventory_is_full(): void
    {
        $player = $this->signInPlayer(level: 1, gold: 1_000_000);
        $equipped = $player->weapons()->create(['design_id' => 'standard-cannon']);
        $player->ships()->create([
            'design_id' => 'royal-lion-armada-brig', 'name' => 'Brig', 'owned_weapon_id' => $equipped->id, 'completes_at' => now(),
        ]);
        $player->weapons()->create(['design_id' => 'standard-cannon', 'stashed' => true]);
        for ($i = 2; $i < OwnedWeapon::INVENTORY_CAPACITY; $i++) {
            $player->weapons()->create(['design_id' => 'standard-cannon']);
        }

        $this->postJson('/api/weapons', ['designId' => 'standard-cannon'])->assertCreated();
        $this->postJson('/api/weapons', ['designId' => 'standard-cannon'])
            ->assertUnprocessable()->assertJsonValidationErrors('designId');
        $this->postJson('/api/ships', ['type' => 'sloop'])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->assertSame(1, $player->ships()->count());

        $spare = $player->weapons()->where('stashed', false)->whereDoesntHave('ship')->firstOrFail();
        $this->postJson("/api/weapons/{$spare->id}/stash")->assertOk();
        $this->postJson('/api/weapons', ['designId' => 'standard-cannon'])->assertCreated();
    }

    public function test_stashed_weapons_can_be_returned_or_sold_for_their_sell_price(): void
    {
        $player = $this->signInPlayer(level: 1, gold: 0);
        $returned = $player->weapons()->create(['design_id' => 'standard-cannon', 'stashed' => true]);
        $sold = $player->weapons()->create(['design_id' => 'ironfang', 'enhancement' => 2, 'stashed' => true]);
        $spare = $player->weapons()->create(['design_id' => 'standard-cannon']);
        $foreign = User::factory()->create()->player()->create([
            'name' => 'Other Captain', 'name_key' => 'other captain', 'faction' => 'crimson-corsairs', 'level' => 1, 'gold' => 0,
        ])->weapons()->create(['design_id' => 'standard-cannon', 'stashed' => true]);
        $ironfang = app(WeaponCatalog::class)->find('ironfang');
        $price = intdiv(($ironfang->purchasePrice() + $ironfang->enhancementCost(0) + $ironfang->enhancementCost(1)) * WeaponDesign::SELL_PERCENT, 100);

        $this->assertSame($price, $ironfang->sellPrice(2));
        $this->deleteJson("/api/weapons/{$returned->id}/stash")->assertOk()
            ->assertJsonPath('weapons.0.stashed', false);
        $this->deleteJson("/api/weapons/{$returned->id}/stash")->assertUnprocessable()->assertJsonValidationErrors('weaponId');

        $this->deleteJson("/api/weapons/{$spare->id}")->assertUnprocessable()->assertJsonValidationErrors('weaponId');
        $this->deleteJson("/api/weapons/{$sold->id}")->assertOk()->assertJsonPath('player.gold', $price);
        $this->assertModelMissing($sold);

        $this->deleteJson("/api/weapons/{$foreign->id}")->assertNotFound();
        $this->deleteJson("/api/weapons/{$foreign->id}/stash")->assertNotFound();
        $this->assertModelExists($foreign);

        $back = $player->weapons()->create(['design_id' => 'standard-cannon', 'stashed' => true]);
        for ($i = $player->weapons()->where('stashed', false)->count(); $i < OwnedWeapon::INVENTORY_CAPACITY; $i++) {
            $player->weapons()->create(['design_id' => 'standard-cannon']);
        }
        $this->deleteJson("/api/weapons/{$back->id}/stash")->assertUnprocessable()->assertJsonValidationErrors('weaponId');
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
