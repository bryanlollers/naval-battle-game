<?php

namespace Tests\Feature;

use App\Data\ShipUpgrades;
use App\Enums\ShipFaction;
use App\Enums\ShipType;
use App\Models\OwnedWeapon;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlayerPortTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_an_account_and_signs_in_pending_onboarding(): void
    {
        $this->postJson('/sign-up', [
            'email' => '  Captain@Example.test  ',
            'password' => 'harbor-password',
            'password_confirmation' => 'different-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertGuest();

        $this->postJson('/sign-up', [
            'email' => 'captain@example.test',
            'password' => "harbor\0password",
            'password_confirmation' => "harbor\0password",
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/sign-up', [
            'email' => '  Captain@Example.test  ',
            'password' => 'harbor-password',
            'password_confirmation' => 'harbor-password',
        ])->assertNoContent();

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('captain@example.test', $user->email);
        $this->assertNull($user->name);
        $this->assertDatabaseCount('players', 0);
        $this->getJson('/session')->assertOk()->assertJsonPath('state', 'onboarding');
        $this->getJson('/api/game')->assertForbidden();
        $this->withoutVite()->get('/onboarding')->assertOk();

        $this->postJson('/sign-out')->assertNoContent();
        $this->assertGuest();
        $this->getJson('/session')->assertJsonPath('state', 'guest');
        $this->postJson('/sign-up', [
            'email' => 'CAPTAIN@example.test',
            'password' => 'harbor-password',
            'password_confirmation' => 'harbor-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/sign-in', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/sign-in', ['email' => 'CAPTAIN@example.test', 'password' => 'harbor-password'])
            ->assertNoContent();
        $this->getJson('/session')->assertJsonPath('state', 'onboarding');
    }

    #[DataProvider('starterFactions')]
    public function test_confirmation_provisions_one_starter_ship_and_equipped_cannon(string $faction): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/onboarding', ['name' => '  Sea   Captain  ', 'faction' => $faction, 'confirmed' => true])
            ->assertNoContent();
        $this->postJson('/api/onboarding', ['name' => 'Other Captain', 'faction' => 'royal-lion-armada', 'confirmed' => true])
            ->assertNoContent();

        $player = $user->player()->sole();
        $ship = $player->ships()->sole();
        $this->assertSame('Sea Captain', $player->name);
        $this->assertSame($faction, $player->faction->value);
        $this->assertSame(1, $player->level);
        $this->assertSame($faction.'-sloop', $ship->design_id);
        $weapon = $player->weapons()->sole();
        $this->assertSame($weapon->id, $ship->owned_weapon_id);
        $this->assertSame('standard-cannon', $weapon->design_id);
        $this->assertSame(0, $weapon->enhancement);
        $fleet = $player->fleets()->sole();
        $this->assertSame('Fleet 1', $fleet->name);
        $this->assertSame($ship->id, $fleet->slots()->sole()->owned_ship_id);
        $this->assertSame(1, $fleet->slots()->sole()->position);
        $this->assertSame([50_000, 1], [$player->gold, $player->current_day]);
        $this->assertSame(1, $ship->completes_on_day);
        $skiff = $player->salvageShips()->sole();
        $this->assertSame(['small', 1], [$skiff->size->value, $skiff->completes_on_day]);

        $this->getJson('/session')->assertOk()->assertJsonPath('state', 'ready')
            ->assertHeaderContains('Cache-Control', 'no-store');
        $this->withoutVite()->get('/port')->assertOk();
        $this->getJson('/api/game')->assertOk()
            ->assertJsonPath('player.level', 1)
            ->assertJsonPath('ships.0.weapon.name', 'Standard Cannon')
            ->assertJsonPath('ships.0.weapon.rarity', 'common')
            ->assertJsonPath('ships.0.weapon.icon', 'standard-cannon')
            ->assertJsonPath('ships.0.weapon.enhancement', 0)
            ->assertJsonPath('ships.0.weapon.baseDamage', 20)
            ->assertJsonPath('weapons.0.shipId', $ship->id)
            ->assertJsonPath('ships.0.stats.hullPoints', 131)
            ->assertJsonPath('ships.0.upgrades.rudder', 0)
            ->assertJsonPath('fleets.0.name', 'Fleet 1')
            ->assertJsonPath('fleets.0.shipIds', [$ship->id])
            ->assertJsonPath('salvageShips', [[
                'id' => $skiff->id, 'size' => 'small', 'name' => 'Skiff', 'completesOnDay' => 1, 'sellPrice' => 12_500, 'dispatch' => null,
            ]])
            ->assertJsonPath('maxFleets', 10);
    }

    public static function starterFactions(): array
    {
        return array_map(fn (ShipFaction $faction) => [$faction->value], ShipFaction::selectable());
    }

    public function test_confirmation_requires_a_valid_name_faction_and_explicit_confirmation(): void
    {
        $this->getJson('/api/game')->assertUnauthorized();
        $this->postJson('/sign-out')->assertUnauthorized();
        $this->postJson('/api/onboarding')->assertUnauthorized();
        $this->getJson('/api/onboarding/factions')->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/onboarding/factions')->assertOk()
            ->assertJsonCount(6, 'factions')
            ->assertJsonPath('factions.5.id', 'royal-lion-armada');
        $this->postJson('/api/onboarding', ['name' => '-Bad Name', 'faction' => 'dreadtide-legion'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'faction', 'confirmed']);
        $this->assertDatabaseCount('players', 0);

        $this->postJson('/api/onboarding', ['name' => 'Sea Captain', 'faction' => 'crimson-corsairs', 'confirmed' => true])
            ->assertNoContent();

        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => 'sea captain', 'faction' => 'royal-lion-armada', 'confirmed' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('players', 1);
        $this->assertDatabaseCount('owned_ships', 1);
        $this->assertDatabaseCount('fleets', 1);
        $this->assertDatabaseCount('fleet_slots', 1);
        $this->assertDatabaseCount('owned_weapons', 1);
    }

    public function test_ship_renames_and_fleet_edits_are_scoped_to_the_player(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/onboarding', ['name' => 'Fleet Captain', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertNoContent();
        $player = $user->player()->sole();
        $first = $player->ships()->sole()->id;
        $second = $this->addShip($player);
        $third = $this->addShip($player);
        $fourth = $this->addShip($player);
        $otherPlayer = User::factory()->create()->player()->create([
            'name' => 'Other Captain', 'name_key' => 'other captain', 'faction' => 'crimson-corsairs', 'level' => 1,
        ]);
        $foreign = $this->addShip($otherPlayer);

        $this->getJson('/api/game')->assertOk()->assertJsonCount(4, 'ships');
        $this->patchJson("/api/ships/{$foreign}", ['name' => 'Stolen'])->assertNotFound();
        $this->patchJson("/api/ships/{$first}", ['name' => '  Sea Wren  '])->assertOk()->assertJsonPath('name', 'Sea Wren');
        $this->patchJson("/api/ships/{$first}", ['name' => ' '])->assertUnprocessable();
        $this->getJson('/api/game')->assertJsonPath('ships.0.name', 'Sea Wren');

        $fleet = $player->fleets()->sole()->id;
        $foreignFleet = $otherPlayer->fleets()->create(['name' => 'Fleet 1'])->id;

        $this->putJson("/api/fleets/{$fleet}", ['name' => 'Vanguard', 'shipIds' => [$second, $third, $first]])
            ->assertOk()->assertJsonPath('fleets.0.name', 'Vanguard')->assertJsonPath('fleets.0.shipIds', [$second, $third, $first]);
        $this->putJson("/api/fleets/{$fleet}", ['name' => 'Vanguard', 'shipIds' => [$first, $first]])->assertUnprocessable();
        $this->putJson("/api/fleets/{$fleet}", ['name' => 'Vanguard', 'shipIds' => [$first, $second, $third, $fourth]])->assertUnprocessable();
        $this->putJson("/api/fleets/{$fleet}", ['name' => 'Vanguard', 'shipIds' => [$first, $foreign]])->assertNotFound();
        $this->putJson("/api/fleets/{$foreignFleet}", ['name' => 'Stolen', 'shipIds' => []])->assertNotFound();
        $this->deleteJson("/api/fleets/{$foreignFleet}")->assertNotFound();
        $this->getJson('/api/game')->assertJsonPath('fleets.0.shipIds', [$second, $third, $first]);

        $this->postJson('/api/fleets')->assertCreated()->assertJsonPath('fleets.1.name', 'Fleet 1')->assertJsonPath('fleets.1.shipIds', []);
        $spare = $player->fleets()->where('name', 'Fleet 1')->sole()->id;
        $this->putJson("/api/fleets/{$spare}", ['name' => 'Fleet 1', 'shipIds' => [$first]])
            ->assertUnprocessable()->assertJsonValidationErrors('shipIds');
        $this->putJson("/api/fleets/{$spare}", ['name' => 'Fleet 1', 'shipIds' => [$fourth]])->assertOk();
        $this->putJson("/api/fleets/{$fleet}", ['name' => 'Vanguard', 'shipIds' => []])->assertOk()->assertJsonPath('fleets.0.shipIds', []);
        $this->deleteJson("/api/fleets/{$spare}")->assertOk()->assertJsonCount(1, 'fleets');
        $this->assertSame(4, $player->ships()->count());
    }

    public function test_players_can_have_at_most_ten_fleets(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => 'Many Fleets', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertNoContent();

        for ($count = 2; $count <= 10; $count++) {
            $this->postJson('/api/fleets')->assertCreated()->assertJsonCount($count, 'fleets');
        }

        $this->postJson('/api/fleets')->assertUnprocessable()->assertJsonValidationErrors('fleet');
    }

    public function test_weapons_can_be_equipped_from_inventory_or_swapped_between_ships(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/onboarding', ['name' => 'Gun Captain', 'faction' => 'crimson-corsairs', 'confirmed' => true])->assertNoContent();
        $player = $user->player()->sole();
        $first = $player->ships()->sole();
        $starter = $first->owned_weapon_id;
        $second = $player->ships()->findOrFail($this->addShip($player));
        $secondWeapon = $second->owned_weapon_id;
        $spare = $this->addWeapon($player, 'long-gun');
        $otherPlayer = User::factory()->create()->player()->create([
            'name' => 'Other Captain', 'name_key' => 'other captain', 'faction' => 'royal-lion-armada', 'level' => 1,
        ]);
        $foreignWeapon = $this->addWeapon($otherPlayer, 'mortar');
        $foreignShip = $this->addShip($otherPlayer);

        // From inventory: the replaced weapon returns to the inventory.
        // The response holds only what changed: the ship and both weapons.
        $this->putJson("/api/ships/{$first->id}/weapon", ['weaponId' => $spare])->assertOk()
            ->assertJsonCount(1, 'ships')
            ->assertJsonPath('ships.0.weapon.name', 'Long Gun')
            ->assertJsonCount(2, 'weapons')
            ->assertJsonPath('weapons.0.id', $starter)
            ->assertJsonPath('weapons.0.shipId', null);

        // From another ship: the two ships swap weapons, and both come back.
        $this->putJson("/api/ships/{$first->id}/weapon", ['weaponId' => $secondWeapon])->assertOk()
            ->assertJsonPath('ships.0.id', $first->id)
            ->assertJsonPath('ships.1.id', $second->id)
            ->assertJsonPath('ships.1.weapon.id', $spare)
            ->assertJsonCount(2, 'weapons');
        $this->assertSame($secondWeapon, $first->refresh()->owned_weapon_id);
        $this->assertSame($spare, $second->refresh()->owned_weapon_id);

        // Re-equipping the current weapon changes nothing.
        $this->putJson("/api/ships/{$first->id}/weapon", ['weaponId' => $secondWeapon])->assertOk();
        $this->assertSame($secondWeapon, $first->refresh()->owned_weapon_id);

        $this->putJson("/api/ships/{$first->id}/weapon", [])->assertUnprocessable();
        $this->putJson("/api/ships/{$first->id}/weapon", ['weaponId' => $foreignWeapon])->assertNotFound();
        $this->putJson("/api/ships/{$foreignShip}/weapon", ['weaponId' => $starter])->assertNotFound();
        $this->assertSame(3, $player->weapons()->count());
        $this->assertSame(0, $player->ships()->whereNull('owned_weapon_id')->count());
    }

    public function test_shipyard_builds_ships_of_the_player_faction_with_a_cannon(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/onboarding', ['name' => 'Yard Captain', 'faction' => 'crimson-corsairs', 'confirmed' => true])->assertNoContent();
        $player = $user->player()->sole();

        $this->getJson('/api/game')->assertOk()
            ->assertJsonCount(8, 'shipyard.designs')
            ->assertJsonPath('shipyard.designs.*.category', ['combat', 'combat', 'combat', 'combat', 'salvage', 'salvage', 'salvage', 'salvage'])
            ->assertJsonPath('shipyard.designs.*.name', ['Crimson Sloop', 'Crimson Brig', 'Crimson Frigate', 'Crimson Galleon', 'Skiff', 'Schooner', 'Merchantman', 'Indiaman'])
            ->assertJsonPath('shipyard.designs.5.goldMultiplier', 1.5)
            ->assertJsonMissingPath('shipyard.designs.5.stats')
            ->assertJsonPath('player.faction.id', 'crimson-corsairs')
            ->assertJsonPath('player.faction.name', 'Crimson Corsairs')
            ->assertJsonPath('shipyard.designs.0.faction', 'crimson-corsairs')
            ->assertJsonPath('shipyard.maxUpgradeLevel', ShipUpgrades::MAX_LEVEL)
            ->assertJsonPath('shipyard.partGains.galleon.armor-plating', 4)
            ->assertJsonPath('shipyard.designs.0.cost', 50_000)
            ->assertJsonPath('shipyard.designs.3.cost', 200_000)
            ->assertJsonPath('shipyard.designs.*.buildDays', [2, 4, 6, 8, 2, 4, 6, 8])
            ->assertJsonPath('player.gold', 50_000)
            ->assertJsonPath('player.currentDay', 1);

        $player->update(['gold' => 49_999]);
        $this->postJson('/api/ships', ['type' => 'sloop'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $player->update(['gold' => 205_000]);

        $this->postJson('/api/ships', ['type' => 'galleon'])->assertCreated()
            ->assertJsonPath('player.gold', 5_000)
            // Only the new ship and its weapon: the client merges them into its lists.
            ->assertJsonCount(1, 'ships')
            ->assertJsonCount(1, 'weapons')
            ->assertJsonMissingPath('fleets')
            ->assertJsonPath('ships.0.type', 'galleon')
            ->assertJsonPath('ships.0.faction', 'crimson-corsairs')
            ->assertJsonPath('ships.0.name', 'Crimson Galleon')
            ->assertJsonPath('ships.0.weapon.name', 'Standard Cannon');
        $this->getJson('/api/game')->assertJsonCount(2, 'ships')
            ->assertJsonPath('fleets.0.shipIds', [$player->ships()->orderBy('id')->first()->id]);

        $this->postJson('/api/ships', ['type' => 'dinghy'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->postJson('/api/ships', [])->assertUnprocessable();
        $this->assertSame(2, $player->ships()->count());
        $this->assertSame(2, $player->weapons()->count());
    }

    public function test_ships_under_construction_cannot_be_used_until_their_completion_day(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/onboarding', ['name' => 'Slow Builder', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertNoContent();
        $player = $user->player()->sole();
        $player->update(['gold' => 150_000]);
        $starter = $player->ships()->sole();
        $starterWeapon = $starter->owned_weapon_id;

        $this->postJson('/api/ships', ['type' => 'frigate'])->assertCreated()
            ->assertJsonPath('ships.0.completesOnDay', 7);
        $this->getJson('/api/game')->assertJsonPath('ships.0.completesOnDay', 1);
        $frigate = $player->ships()->where('design_id', 'royal-lion-armada-frigate')->sole();
        $player->update(['gold' => 400_000]);

        $this->postJson('/api/ships', ['type' => 'frigate'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->postJson('/api/ships', ['type' => 'sloop'])->assertCreated();
        $this->postJson('/api/ships', ['type' => 'brig'])->assertCreated()->assertJsonPath('player.gold', 250_000);

        $fleet = $player->fleets()->sole();
        $this->putJson("/api/fleets/{$fleet->id}", ['name' => 'Fleet 1', 'shipIds' => [$starter->id, $frigate->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('shipIds');
        $this->postJson("/api/ships/{$frigate->id}/upgrades", ['part' => 'hull'])
            ->assertUnprocessable()->assertJsonValidationErrors('part');
        $this->putJson("/api/ships/{$frigate->id}/weapon", ['weaponId' => $starterWeapon])
            ->assertUnprocessable()->assertJsonValidationErrors('weaponId');
        $this->putJson("/api/ships/{$starter->id}/weapon", ['weaponId' => $frigate->owned_weapon_id])
            ->assertUnprocessable()->assertJsonValidationErrors('weaponId');
        $this->assertSame([$starter->id], $fleet->slots()->pluck('owned_ship_id')->all());

        $this->travel(30)->days();
        $this->postJson("/api/ships/{$frigate->id}/upgrades", ['part' => 'hull'])->assertUnprocessable();

        $player->update(['current_day' => 7]);
        $this->actingAs(User::findOrFail($player->user_id));
        $this->postJson('/api/ships', ['type' => 'frigate'])->assertCreated();

        $this->putJson("/api/fleets/{$fleet->id}", ['name' => 'Fleet 1', 'shipIds' => [$starter->id, $frigate->id]])->assertOk();
        $this->postJson("/api/ships/{$frigate->id}/upgrades", ['part' => 'hull'])->assertOk();
    }

    public function test_shipyard_builds_up_to_four_salvage_ships_outside_the_combat_inventory(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/onboarding', ['name' => 'Salvor', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertNoContent();
        $player = $user->player()->sole();
        $player->update(['gold' => 99_999]);
        $weapons = $player->weapons()->count();

        $this->postJson('/api/salvage-ships', ['size' => 'small'])->assertCreated()
            ->assertJsonPath('player.gold', 49_999)
            ->assertJsonPath('salvageShips.1.name', 'Skiff');
        $this->postJson('/api/salvage-ships', ['size' => 'medium'])->assertUnprocessable()
            ->assertJsonValidationErrors(['size' => 'Not enough gold to build a Schooner.']);
        $this->postJson('/api/salvage-ships', ['size' => 'huge'])->assertUnprocessable()->assertJsonValidationErrors('size');

        while ($player->weapons()->where('stashed', false)->count() < OwnedWeapon::INVENTORY_CAPACITY) {
            $player->weapons()->create(['design_id' => 'standard-cannon']);
        }
        $player->update(['gold' => 500_000]);
        $this->postJson('/api/salvage-ships', ['size' => 'medium'])->assertCreated()
            ->assertJsonPath('player.gold', 400_000)
            ->assertJsonPath('salvageShips.2.name', 'Schooner')
            ->assertJsonPath('salvageShips.2.completesOnDay', 5);
        $this->postJson('/api/salvage-ships', ['size' => 'extra-large'])->assertCreated()
            ->assertJsonPath('player.gold', 200_000)
            ->assertJsonPath('salvageShips.3.completesOnDay', 9);
        $this->postJson('/api/salvage-ships', ['size' => 'medium'])->assertUnprocessable()
            ->assertJsonValidationErrors(['size' => 'You can own at most 4 salvage ships.']);

        $this->assertSame(4, $player->salvageShips()->count());
        $this->assertSame(1, $player->ships()->count());
        $this->assertSame(OwnedWeapon::INVENTORY_CAPACITY, $player->weapons()->count());
        $this->assertGreaterThanOrEqual($weapons, OwnedWeapon::INVENTORY_CAPACITY);
        $this->getJson('/api/game')->assertOk()
            ->assertJsonCount(1, 'ships')
            ->assertJsonPath('salvageShips.*.size', ['small', 'small', 'medium', 'extra-large']);
    }

    public function test_combat_ships_sell_for_a_quarter_of_build_and_upgrade_cost_returning_their_weapon(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/onboarding', ['name' => 'Seller', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertNoContent();
        $player = $user->player()->sole();
        $starter = $player->ships()->sole();
        $fleet = $player->fleets()->sole();

        $this->deleteJson("/api/ships/{$starter->id}")->assertUnprocessable()
            ->assertJsonValidationErrors(['ship' => 'You must keep at least one completed combat ship.']);

        $player->update(['gold' => 1_000_000]);
        $this->postJson('/api/ships', ['type' => 'sloop'])->assertCreated();
        $this->deleteJson("/api/ships/{$starter->id}")->assertUnprocessable()
            ->assertJsonValidationErrors(['ship' => 'You must keep at least one completed combat ship.']);
        $this->assertNotNull($starter->fresh());

        $player->ships()->whereKeyNot($starter->id)->update(['completes_on_day' => $player->fresh()->current_day]);
        $starter->forceFill(['hull' => 2])->save();
        $player->update(['gold' => 0]);
        $weaponId = $starter->owned_weapon_id;
        $expected = intdiv((ShipType::Sloop->buildCost() + ShipUpgrades::cost(ShipType::Sloop, 0) + ShipUpgrades::cost(ShipType::Sloop, 1)) * 25, 100);

        $this->deleteJson("/api/ships/{$starter->id}")->assertOk()
            ->assertJsonPath('player.gold', $expected)
            ->assertJsonPath('weapons.0.id', $weaponId)
            ->assertJsonPath('weapons.0.shipId', null)
            ->assertJsonPath('fleets.0.shipIds', []);

        $this->assertNull($starter->fresh());
        $this->assertSame([], $fleet->slots()->pluck('owned_ship_id')->all());
        $this->assertFalse($player->weapons()->findOrFail($weaponId)->stashed);

        $other = User::factory()->create();
        $this->actingAs($other);
        $this->postJson('/api/onboarding', ['name' => 'Other', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertNoContent();
        $this->deleteJson('/api/ships/'.$player->ships()->value('id'))->assertNotFound();
    }

    public function test_salvage_ships_sell_for_a_quarter_of_build_cost_unless_on_a_mission(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/onboarding', ['name' => 'Salvor', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertNoContent();
        $player = $user->player()->sole();
        $skiff = $player->salvageShips()->sole();
        $player->update(['gold' => 0]);

        $this->getJson('/api/game')->assertOk()->assertJsonPath('salvageShips.0.sellPrice', 12_500);

        $skiff->dispatch()->create(['player_id' => $player->id, 'mission_id' => 'test-mission', 'days' => 2, 'gold' => 6_000, 'completes_on_day' => 3]);
        $this->deleteJson("/api/salvage-ships/{$skiff->id}")->assertUnprocessable()
            ->assertJsonValidationErrors(['ship' => 'Skiff cannot be sold while on a salvage mission.']);

        $skiff->dispatch()->delete();
        $this->deleteJson("/api/salvage-ships/{$skiff->id}")->assertOk()
            ->assertJsonPath('player.gold', 12_500)
            ->assertJsonPath('salvageShips', []);
    }

    public function test_shipyard_upgrades_owned_ship_parts_up_to_the_maximum(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/onboarding', ['name' => 'Refit Captain', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertNoContent();
        $ship = $user->player()->sole()->ships()->sole();
        $otherPlayer = User::factory()->create()->player()->create([
            'name' => 'Other Captain', 'name_key' => 'other captain', 'faction' => 'crimson-corsairs', 'level' => 1,
        ]);
        $foreignShip = $this->addShip($otherPlayer);
        $player = $user->player()->sole();
        $cost = ShipUpgrades::cost(ShipType::Sloop, 0);
        $player->update(['gold' => $cost - 1]);

        $this->postJson("/api/ships/{$ship->id}/upgrades", ['part' => 'armor-plating'])
            ->assertUnprocessable()->assertJsonValidationErrors('part');
        $this->assertSame(0, $ship->refresh()->armor_plating);

        $player->update(['gold' => $cost + ShipUpgrades::cost(ShipType::Sloop, 1)]);
        $this->postJson("/api/ships/{$ship->id}/upgrades", ['part' => 'armor-plating'])->assertOk()
            ->assertJsonPath('player.gold', ShipUpgrades::cost(ShipType::Sloop, 1))
            ->assertJsonPath('ships.0.upgradeCosts.armor-plating', ShipUpgrades::cost(ShipType::Sloop, 1))
            ->assertJsonPath('ships.0.upgrades.armorPlating', 1)
            ->assertJsonPath('ships.0.stats.defense', 7);

        $ship->forceFill(['hull' => ShipUpgrades::MAX_LEVEL])->save();
        $this->postJson("/api/ships/{$ship->id}/upgrades", ['part' => 'hull'])
            ->assertUnprocessable()->assertJsonValidationErrors('part');
        $this->assertSame(ShipUpgrades::MAX_LEVEL, $ship->refresh()->hull);

        $this->postJson("/api/ships/{$ship->id}/upgrades", ['part' => 'cannons'])->assertUnprocessable();
        $this->postJson("/api/ships/{$foreignShip}/upgrades", ['part' => 'hull'])->assertNotFound();
        $this->assertSame(0, $otherPlayer->ships()->sole()->hull);
    }

    private function addShip(Player $player): int
    {
        return $player->ships()->create([
            'design_id' => 'royal-lion-armada-brig',
            'name' => 'Brig',
            'owned_weapon_id' => $this->addWeapon($player, 'standard-cannon'),
            'completes_on_day' => 1,
        ])->id;
    }

    private function addWeapon(Player $player, string $designId): int
    {
        return $player->weapons()->create(['design_id' => $designId])->id;
    }
}
